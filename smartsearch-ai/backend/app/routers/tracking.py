from fastapi import APIRouter, Depends, Request
from pydantic import BaseModel
from typing import Optional
from sqlalchemy.orm import Session
from datetime import datetime

from ..database import get_db
from ..models import Tenant, AnalyticsEvent
from ..utils.auth import get_tenant

router = APIRouter(prefix="/track", tags=["Tracking"])


class TrackingEvent(BaseModel):
    event: str
    session_id: str
    timestamp: Optional[int] = None
    page: Optional[str] = None
    product_id: Optional[str] = None
    query: Optional[str] = None
    position: Optional[int] = None
    duration_seconds: Optional[int] = None
    ab_variant: Optional[str] = None  # 'test' | 'control' — set by widget when A/B is active


@router.post("")
async def track_event(
    event: TrackingEvent,
    tenant: Tenant = Depends(get_tenant),
    db: Session = Depends(get_db)
):
    """Track analytics event from widget."""
    
    # Validate event type
    valid_events = ['widget_open', 'widget_close', 'query_sent',
                    'product_click', 'add_to_cart', 'product_view', 'search_no_results']
    
    if event.event not in valid_events:
        return {"success": False, "error": "Invalid event type"}
    
    # Store event
    db_event = AnalyticsEvent(
        tenant_id=tenant.id,
        event_type=event.event,
        session_id=event.session_id,
        product_id=event.product_id,
        query=event.query,
        page_url=event.page,
        position=event.position,
        duration_seconds=event.duration_seconds,
        ab_variant=event.ab_variant if event.ab_variant in ("test", "control") else None,
    )
    db.add(db_event)
    db.commit()
    
    return {"success": True}


@router.get("/stats")
async def get_stats(
    days: int = 30,
    tenant: Tenant = Depends(get_tenant),
    db: Session = Depends(get_db)
):
    """Get analytics stats for dashboard."""
    from sqlalchemy import func
    from datetime import timedelta
    
    cutoff = datetime.utcnow() - timedelta(days=days)
    
    # Total searches
    total_searches = db.query(func.count(AnalyticsEvent.id)).filter(
        AnalyticsEvent.tenant_id == tenant.id,
        AnalyticsEvent.event_type == 'query_sent',
        AnalyticsEvent.created_at >= cutoff
    ).scalar()
    
    # Total clicks
    total_clicks = db.query(func.count(AnalyticsEvent.id)).filter(
        AnalyticsEvent.tenant_id == tenant.id,
        AnalyticsEvent.event_type == 'product_click',
        AnalyticsEvent.created_at >= cutoff
    ).scalar()
    
    # Add to cart events
    add_to_cart = db.query(func.count(AnalyticsEvent.id)).filter(
        AnalyticsEvent.tenant_id == tenant.id,
        AnalyticsEvent.event_type == 'add_to_cart',
        AnalyticsEvent.created_at >= cutoff
    ).scalar()
    
    # CTR
    ctr = round((total_clicks / total_searches * 100), 2) if total_searches > 0 else 0
    
    # Top queries
    top_queries = db.query(
        AnalyticsEvent.query,
        func.count(AnalyticsEvent.id).label('count')
    ).filter(
        AnalyticsEvent.tenant_id == tenant.id,
        AnalyticsEvent.event_type == 'query_sent',
        AnalyticsEvent.query.isnot(None),
        AnalyticsEvent.created_at >= cutoff
    ).group_by(
        AnalyticsEvent.query
    ).order_by(
        func.count(AnalyticsEvent.id).desc()
    ).limit(10).all()
    
    return {
        "period_days": days,
        "total_searches": total_searches,
        "total_clicks": total_clicks,
        "add_to_cart": add_to_cart,
        "ctr_percent": ctr,
        "top_queries": [{"query": q, "count": c} for q, c in top_queries],
        "queries_this_month": tenant.queries_this_month,
        "monthly_limit": tenant.monthly_query_limit
    }
