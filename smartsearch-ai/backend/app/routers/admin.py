from fastapi import APIRouter, Depends, HTTPException, Header
from pydantic import BaseModel
from sqlalchemy.orm import Session
import secrets

from ..config import get_settings
from ..database import get_db
from ..models import Tenant, PlanType

router = APIRouter(prefix="/admin", tags=["Admin"])


def require_admin_key(x_admin_key: str | None = Header(default=None, alias="X-Admin-Key")):
    secret = (get_settings().admin_secret_key or "").strip()
    if not secret:
        raise HTTPException(
            status_code=503,
            detail="Admin API disabled: set ADMIN_SECRET_KEY environment variable",
        )
    if not x_admin_key or x_admin_key != secret:
        raise HTTPException(status_code=403, detail="Invalid admin key")
    return True


class CreateTenantRequest(BaseModel):
    store_url: str
    store_name: str = ""
    plan: str = "starter"


class TenantResponse(BaseModel):
    id: int
    api_key: str
    store_url: str
    store_name: str
    plan: str
    monthly_query_limit: int
    active: bool


@router.post("/tenants", response_model=TenantResponse)
async def create_tenant(
    request: CreateTenantRequest,
    db: Session = Depends(get_db),
    _admin: bool = Depends(require_admin_key),
):
    """Create a new tenant (store) - Admin only."""
    
    # Generate unique API key
    api_key = f"sk_live_{secrets.token_hex(24)}"
    
    # Set limits based on plan
    limits = {
        "starter": 1000,
        "pro": 5000,
        "agency": 25000
    }
    
    tenant = Tenant(
        api_key=api_key,
        store_url=request.store_url,
        store_name=request.store_name,
        plan=PlanType(request.plan),
        monthly_query_limit=limits.get(request.plan, 1000)
    )
    
    db.add(tenant)
    db.commit()
    db.refresh(tenant)
    
    return TenantResponse(
        id=tenant.id,
        api_key=tenant.api_key,
        store_url=tenant.store_url,
        store_name=tenant.store_name or "",
        plan=tenant.plan.value,
        monthly_query_limit=tenant.monthly_query_limit,
        active=tenant.active
    )


@router.get("/tenants")
async def list_tenants(
    db: Session = Depends(get_db),
    _admin: bool = Depends(require_admin_key),
):
    """List all tenants - Admin only."""
    
    tenants = db.query(Tenant).all()
    return [
        {
            "id": t.id,
            "store_url": t.store_url,
            "store_name": t.store_name,
            "plan": t.plan.value,
            "product_count": t.product_count,
            "queries_this_month": t.queries_this_month,
            "active": t.active,
            "created_at": t.created_at.isoformat() if t.created_at else None
        }
        for t in tenants
    ]


@router.post("/tenants/{tenant_id}/reset-usage")
async def reset_usage(
    tenant_id: int,
    db: Session = Depends(get_db),
    _admin: bool = Depends(require_admin_key),
):
    """Reset monthly usage counter - run this on 1st of each month."""
    
    tenant = db.query(Tenant).filter(Tenant.id == tenant_id).first()
    if not tenant:
        raise HTTPException(status_code=404, detail="Tenant not found")
    
    tenant.queries_this_month = 0
    db.commit()
    
    return {"success": True, "message": f"Usage reset for tenant {tenant_id}"}


@router.post("/reset-all-usage")
async def reset_all_usage(
    db: Session = Depends(get_db),
    _admin: bool = Depends(require_admin_key),
):
    """Reset usage for all tenants - run monthly via cron."""
    
    db.query(Tenant).update({Tenant.queries_this_month: 0})
    db.commit()
    
    return {"success": True, "message": "All tenant usage reset"}
