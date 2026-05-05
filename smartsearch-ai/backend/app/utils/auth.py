from fastapi import HTTPException, Header, Depends
from sqlalchemy.orm import Session
from ..database import get_db
from ..models import Tenant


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
    """Check if tenant has exceeded rate limit."""
    if tenant.queries_this_month >= tenant.monthly_query_limit:
        raise HTTPException(
            status_code=429,
            detail={
                "error": "Rate limit exceeded",
                "limit": tenant.monthly_query_limit,
                "used": tenant.queries_this_month,
                "upgrade_url": "[yoursite.com](https://yoursite.com/pricing)"
            }
        )
    return tenant
