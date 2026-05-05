from fastapi import APIRouter, Depends, HTTPException, BackgroundTasks
from pydantic import BaseModel
from typing import Optional
from sqlalchemy.orm import Session
from datetime import datetime

from ..database import get_db
from ..models import Tenant, SyncLog
from ..utils.auth import get_tenant
from ..services.embedding import embedding_service
from ..services.vector_search import vector_search
from ..services.cache import cache_service

router = APIRouter(prefix="/products", tags=["Products"])


class ProductPayload(BaseModel):
    id: int
    name: str
    description: str = ""
    short_description: str = ""
    price: float
    sale_price: Optional[float] = None
    categories: list = []
    tags: list = []
    attributes: dict = {}
    image_url: str = ""
    product_url: str = ""
    in_stock: bool = True
    stock_quantity: int = 0


class BatchSyncRequest(BaseModel):
    products: list[ProductPayload]


class UpsertResponse(BaseModel):
    success: bool
    product_id: int
    message: str


class BatchSyncResponse(BaseModel):
    success: bool
    synced: int
    failed: int
    errors: list = []


@router.post("/upsert", response_model=UpsertResponse)
async def upsert_product(
    product: ProductPayload,
    tenant: Tenant = Depends(get_tenant),
    db: Session = Depends(get_db)
):
    """Insert or update a single product."""
    try:
        # Generate embedding
        vector = embedding_service.embed_product(product.model_dump())
        
        # Upsert to vector database
        success = vector_search.upsert_product(
            tenant_id=tenant.id,
            product=product.model_dump(),
            vector=vector
        )
        
        if success:
            # Invalidate cache for this tenant
            cache_service.invalidate_tenant(tenant.id)
            
            # Update product count
            tenant.product_count = vector_search.get_product_count(tenant.id)
            tenant.last_sync_at = datetime.utcnow()
            db.commit()
            
            return UpsertResponse(
                success=True,
                product_id=product.id,
                message="Product indexed successfully"
            )
        else:
            raise HTTPException(status_code=500, detail="Failed to index product")
    
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/sync/batch", response_model=BatchSyncResponse)
async def sync_batch(
    request: BatchSyncRequest,
    background_tasks: BackgroundTasks,
    tenant: Tenant = Depends(get_tenant),
    db: Session = Depends(get_db)
):
    """Sync a batch of products (up to 100 per request)."""
    if len(request.products) > 100:
        raise HTTPException(
            status_code=400, 
            detail="Maximum 100 products per batch"
        )
    
    synced = 0
    failed = 0
    errors = []
    
    for product in request.products:
        try:
            vector = embedding_service.embed_product(product.model_dump())
            success = vector_search.upsert_product(
                tenant_id=tenant.id,
                product=product.model_dump(),
                vector=vector
            )
            if success:
                synced += 1
            else:
                failed += 1
                errors.append({"product_id": product.id, "error": "Indexing failed"})
        except Exception as e:
            failed += 1
            errors.append({"product_id": product.id, "error": str(e)})
    
    # Update tenant stats
    tenant.product_count = vector_search.get_product_count(tenant.id)
    tenant.last_sync_at = datetime.utcnow()
    db.commit()
    
    # Invalidate cache
    cache_service.invalidate_tenant(tenant.id)
    
    # Log sync
    sync_log = SyncLog(
        tenant_id=tenant.id,
        status="success" if failed == 0 else ("partial" if synced > 0 else "error"),
        products_synced=synced,
        products_failed=failed,
        completed_at=datetime.utcnow()
    )
    db.add(sync_log)
    db.commit()
    
    return BatchSyncResponse(
        success=failed == 0,
        synced=synced,
        failed=failed,
        errors=errors[:10]  # Limit error details
    )


@router.delete("/{product_id}")
async def delete_product(
    product_id: int,
    tenant: Tenant = Depends(get_tenant),
    db: Session = Depends(get_db)
):
    """Delete a product from the index."""
    try:
        vector_search.delete_product(tenant.id, str(product_id))
        
        # Update count
        tenant.product_count = vector_search.get_product_count(tenant.id)
        db.commit()
        
        # Invalidate cache
        cache_service.invalidate_tenant(tenant.id)
        
        return {"success": True, "message": f"Product {product_id} deleted"}
    
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/count")
async def get_product_count(tenant: Tenant = Depends(get_tenant)):
    """Get total indexed product count."""
    count = vector_search.get_product_count(tenant.id)
    return {"count": count, "last_sync": tenant.last_sync_at}
