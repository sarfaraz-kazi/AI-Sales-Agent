from sentence_transformers import SentenceTransformer
from ..config import get_settings
import numpy as np

settings = get_settings()


class EmbeddingService:
    """Generate embeddings using sentence-transformers (runs locally, free)."""
    
    _instance = None
    _model = None
    
    def __new__(cls):
        if cls._instance is None:
            cls._instance = super().__new__(cls)
        return cls._instance
    
    def __init__(self):
        if self._model is None:
            print(f"Loading embedding model: {settings.embedding_model}")
            self._model = SentenceTransformer(settings.embedding_model)
            print("Model loaded successfully")
    
    def embed_text(self, text: str) -> list:
        """Generate embedding vector for text."""
        vector = self._model.encode(text, normalize_embeddings=True)
        return vector.tolist()
    
    def embed_batch(self, texts: list) -> list:
        """Generate embeddings for multiple texts."""
        vectors = self._model.encode(texts, normalize_embeddings=True, batch_size=32)
        return [v.tolist() for v in vectors]
    
    def embed_product(self, product: dict) -> list:
        """Generate embedding for a product."""
        # Combine relevant fields for rich semantic representation
        text_parts = [
            product.get('name', ''),
            product.get('description', ''),
            product.get('short_description', ''),
            ' '.join(product.get('categories', [])),
            ' '.join(product.get('tags', [])),
        ]
        
        # Add attributes
        attrs = product.get('attributes', {})
        if isinstance(attrs, dict):
            for key, value in attrs.items():
                if isinstance(value, list):
                    text_parts.append(f"{key}: {' '.join(value)}")
                else:
                    text_parts.append(f"{key}: {value}")
        
        combined_text = ' '.join(filter(None, text_parts))
        return self.embed_text(combined_text)


# Singleton instance
embedding_service = EmbeddingService()
