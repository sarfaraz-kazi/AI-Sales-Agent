import time
import redis
from fastapi import HTTPException, Header, Depends
from sqlalchemy.orm import Session
from ..database import get_db
from ..models import Tenant
from ..config import get_settings

_settings = get_settings()
_redis = redis.from_url(_settings.redis_url, decode_responses=True)


async def get_tenant(
    x_api_key: str = Header(..., alias="X-API-Key"),
    db: Session = Depends(get_db)
) -> Tenant:
    """Validate API key and return tenant."""
    tenant = db.query(Tenant).filter(
        Tenant.api_key == x_api_key,
        Tenant.active == True
    ).first()

    if not tenant:
        raise HTTPException(status_code=401, detail="Invalid API key")

    return tenant


async def check_rate_limit(tenant: Tenant = Depends(get_tenant)) -> Tenant:
    """Monthly plan quota."""
    if tenant.queries_this_month >= tenant.monthly_query_limit:
        raise HTTPException(
            status_code=429,
            detail={
                "error": "Rate limit exceeded",
                "limit": tenant.monthly_query_limit,
                "used": tenant.queries_this_month,
                "upgrade_url": "https://yoursite.com/pricing"
            }
        )
    return tenant


async def check_burst_limit(tenant: Tenant = Depends(check_rate_limit)) -> Tenant:
    """
    Per-tenant burst limit (requests per clock minute) to protect CPU/vector DB.
    Uses Redis INCR with key scoped to tenant + UTC minute.
    """
    burst = _settings.burst_queries_per_minute
    if burst <= 0:
        return tenant

    bucket = int(time.time()) // 60
    key = f"ss_burst:{tenant.id}:{bucket}"
    try:
        n = _redis.incr(key)
        if n == 1:
            _redis.expire(key, 120)
        if n > burst:
            raise HTTPException(
                status_code=429,
                detail={
                    "error": "Burst rate limit exceeded",
                    "retry_after_seconds": 60 - (int(time.time()) % 60),
                },
            )
    except HTTPException:
        raise
    except Exception:
        # If Redis is down, fail open so search still works (monitor Redis separately).
        pass

    return tenant
