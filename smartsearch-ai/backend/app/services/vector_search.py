from qdrant_client import QdrantClient
from qdrant_client.models import (
    Distance, VectorParams, PointStruct, Filter, 
    FieldCondition, MatchValue, Range, UpdateStatus
)
from ..config import get_settings
from typing import Optional
import uuid

settings = get_settings()


class VectorSearchService:
    """Qdrant vector database service. Connection is lazy — made on first use."""

    def __init__(self):
        self._client: Optional[QdrantClient] = None
        self.collection = settings.qdrant_collection

    def _connect(self) -> QdrantClient:
        """Return the Qdrant client, connecting on first call."""
        if self._client is None:
            self._client = QdrantClient(
                host=settings.qdrant_host,
                port=settings.qdrant_port,
            )
            self._ensure_collection()
        return self._client

    def _ensure_collection(self):
        """Create collection if it doesn't exist (called once after first connect)."""
        collections = self._client.get_collections().collections
        exists = any(c.name == self.collection for c in collections)

        if not exists:
            self._client.create_collection(
                collection_name=self.collection,
                vectors_config=VectorParams(
                    size=settings.embedding_dimension,
                    distance=Distance.COSINE,
                ),
            )
            print(f"Created Qdrant collection: {self.collection}")
    
    def upsert_product(self, tenant_id: int, product: dict, vector: list) -> bool:
        """Insert or update a product in the vector database."""
        client = self._connect()
        point_id = f"{tenant_id}_{product['id']}"
        point_uuid = str(uuid.uuid5(uuid.NAMESPACE_DNS, point_id))

        payload = {
            "tenant_id": tenant_id,
            "product_id": str(product["id"]),
            "name": product.get("name", ""),
            "price": float(product.get("price", 0)),
            "sale_price": float(product.get("sale_price") or product.get("price", 0)),
            "image_url": product.get("image_url", ""),
            "product_url": product.get("product_url", ""),
            "in_stock": product.get("in_stock", True),
            "stock_quantity": product.get("stock_quantity", 0),
            "categories": product.get("categories", []),
            "tags": product.get("tags", []),
            "attributes": product.get("attributes", {}),
        }

        result = client.upsert(
            collection_name=self.collection,
            points=[PointStruct(id=point_uuid, vector=vector, payload=payload)],
        )
        return result.status == UpdateStatus.COMPLETED

    def delete_product(self, tenant_id: int, product_id: str) -> bool:
        """Delete a product from the vector database."""
        client = self._connect()
        point_id = f"{tenant_id}_{product_id}"
        point_uuid = str(uuid.uuid5(uuid.NAMESPACE_DNS, point_id))
        client.delete(collection_name=self.collection, points_selector=[point_uuid])
        return True

    def search(
        self,
        tenant_id: int,
        query_vector: list,
        price_min: Optional[float] = None,
        price_max: Optional[float] = None,
        in_stock_only: bool = True,
        limit: int = 8,
        offset: int = 0,
    ) -> list:
        """Search for similar products with filters."""
        client = self._connect()

        must_conditions = [
            FieldCondition(key="tenant_id", match=MatchValue(value=tenant_id))
        ]

        if in_stock_only:
            must_conditions.append(
                FieldCondition(key="in_stock", match=MatchValue(value=True))
            )

        if price_max is not None:
            must_conditions.append(
                FieldCondition(key="price", range=Range(lte=price_max))
            )

        if price_min is not None:
            must_conditions.append(
                FieldCondition(key="price", range=Range(gte=price_min))
            )

        results = client.search(
            collection_name=self.collection,
            query_vector=query_vector,
            query_filter=Filter(must=must_conditions),
            limit=limit,
            offset=max(0, offset),
            with_payload=True,
        )

        return [
            {**hit.payload, "relevance_score": round(hit.score, 4)}
            for hit in results
        ]

    def get_product_count(self, tenant_id: int) -> int:
        """Get total product count for a tenant."""
        client = self._connect()
        result = client.count(
            collection_name=self.collection,
            count_filter=Filter(
                must=[FieldCondition(key="tenant_id", match=MatchValue(value=tenant_id))]
            ),
        )
        return result.count


# Singleton instance
vector_search = VectorSearchService()
