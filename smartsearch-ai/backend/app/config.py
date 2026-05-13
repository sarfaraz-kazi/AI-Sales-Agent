from pydantic_settings import BaseSettings
from functools import lru_cache


class Settings(BaseSettings):
    # Database
    database_url: str = "postgresql://smartsearch:password@localhost:5432/smartsearch"
    
    # Redis
    redis_url: str = "redis://localhost:6379/0"
    cache_ttl_seconds: int = 600  # 10 minutes
    
    # Qdrant
    qdrant_host: str = "localhost"
    qdrant_port: int = 6333
    qdrant_collection: str = "products"
    
    # Embedding model
    embedding_model: str = "paraphrase-multilingual-MiniLM-L12-v2"
    embedding_dimension: int = 384
    
    # API
    api_prefix: str = "/v1"
    # Production: set CORS_ORIGINS=https://store1.com,https://store2.com
    cors_origins: str = "*"
    
    # Rate limiting
    default_rate_limit: int = 1000  # queries per month
    burst_queries_per_minute: int = 120  # per-tenant rolling minute (Redis)

    # Admin API (tenant provisioning). Set via ADMIN_SECRET_KEY in production.
    admin_secret_key: str = ""

    # Request logging
    log_level: str = "INFO"
    
    class Config:
        env_file = ".env"


@lru_cache()
def get_settings():
    return Settings()
