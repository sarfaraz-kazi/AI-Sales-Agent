from sqlalchemy import Column, Integer, String, Boolean, DateTime, Text, Enum, BigInteger
from sqlalchemy.sql import func
from .database import Base
import enum


class PlanType(str, enum.Enum):
    starter = "starter"
    pro = "pro"
    agency = "agency"


class Tenant(Base):
    __tablename__ = "tenants"
    
    id = Column(Integer, primary_key=True, autoincrement=True)
    api_key = Column(String(64), unique=True, nullable=False, index=True)
    store_url = Column(String(255), nullable=False)
    store_name = Column(String(255))
    plan = Column(Enum(PlanType), default=PlanType.starter)
    monthly_query_limit = Column(Integer, default=1000)
    queries_this_month = Column(Integer, default=0)
    product_count = Column(Integer, default=0)
    last_sync_at = Column(DateTime)
    created_at = Column(DateTime, server_default=func.now())
    active = Column(Boolean, default=True)


class AnalyticsEvent(Base):
    __tablename__ = "analytics_events"
    
    id = Column(BigInteger, primary_key=True, autoincrement=True)
    tenant_id = Column(Integer, nullable=False, index=True)
    event_type = Column(String(50), nullable=False, index=True)
    session_id = Column(String(100))
    product_id = Column(String(50))
    query = Column(Text)
    page_url = Column(Text)
    position = Column(Integer)
    duration_seconds = Column(Integer)
    ab_variant = Column(String(10))   # 'test' | 'control' | NULL (A/B attribution)
    created_at = Column(DateTime, server_default=func.now(), index=True)


class SyncLog(Base):
    __tablename__ = "sync_logs"
    
    id = Column(Integer, primary_key=True, autoincrement=True)
    tenant_id = Column(Integer, nullable=False, index=True)
    status = Column(String(20))  # success, error, partial
    products_synced = Column(Integer, default=0)
    products_failed = Column(Integer, default=0)
    error_message = Column(Text)
    started_at = Column(DateTime, server_default=func.now())
    completed_at = Column(DateTime)
