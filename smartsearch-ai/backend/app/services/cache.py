import redis
import json
import hashlib
from typing import Optional
from ..config import get_settings

settings = get_settings()


class CacheService:
    """Redis cache for search results."""
    
    def __init__(self):
        self.client = redis.from_url(settings.redis_url, decode_responses=True)
        self.ttl = settings.cache_ttl_seconds
    
    def _make_key(
        self,
        tenant_id: int,
        query: str,
        limit: int = 8,
        offset: int = 0,
        in_stock_only: bool = True,
    ) -> str:
        """Generate cache key — must include pagination/stock or pages share wrong results."""
        raw = f"{query.lower().strip()}|{limit}|{offset}|{int(in_stock_only)}"
        query_hash = hashlib.md5(raw.encode()).hexdigest()
        return f"search:{tenant_id}:{query_hash}"
    
    def get(
        self,
        tenant_id: int,
        query: str,
        limit: int = 8,
        offset: int = 0,
        in_stock_only: bool = True,
    ) -> Optional[dict]:
        """Get cached search result."""
        key = self._make_key(tenant_id, query, limit, offset, in_stock_only)
        data = self.client.get(key)
        
        if data:
            return json.loads(data)
        return None
    
    def set(
        self,
        tenant_id: int,
        query: str,
        result: dict,
        limit: int = 8,
        offset: int = 0,
        in_stock_only: bool = True,
    ):
        """Cache search result."""
        key = self._make_key(tenant_id, query, limit, offset, in_stock_only)
        self.client.setex(key, self.ttl, json.dumps(result))
    
    def invalidate_tenant(self, tenant_id: int):
        """Invalidate all cache for a tenant (e.g., after sync)."""
        pattern = f"search:{tenant_id}:*"
        keys = self.client.keys(pattern)
        if keys:
            self.client.delete(*keys)


# Singleton instance
cache_service = CacheService()
