import logging
import sys
import time

from fastapi import FastAPI, Request
from fastapi.middleware.cors import CORSMiddleware
from contextlib import asynccontextmanager
from sqlalchemy import inspect, text

from .config import get_settings
from .database import engine, Base
from .routers import search, products, tracking, admin

settings = get_settings()


def _ensure_analytics_columns():
    """Add missing columns to analytics_events for existing DBs (create_all does not ALTER)."""
    try:
        insp = inspect(engine)
        if "analytics_events" not in insp.get_table_names():
            return
        cols = {c["name"] for c in insp.get_columns("analytics_events")}
        with engine.begin() as conn:
            if "duration_seconds" not in cols:
                conn.execute(text("ALTER TABLE analytics_events ADD COLUMN duration_seconds INTEGER"))
            if "ab_variant" not in cols:
                conn.execute(text("ALTER TABLE analytics_events ADD COLUMN ab_variant VARCHAR(10)"))
    except Exception as e:
        print(f"Analytics column migration (optional): {e}")


@asynccontextmanager
async def lifespan(app: FastAPI):
    log_level = getattr(logging, settings.log_level.upper(), logging.INFO)
    logging.basicConfig(
        level=log_level,
        format="%(asctime)s %(levelname)s [%(name)s] %(message)s",
        stream=sys.stdout,
        force=True,
    )
    log = logging.getLogger("smartsearch")

    # Startup: Create database tables
    Base.metadata.create_all(bind=engine)
    _ensure_analytics_columns()
    log.info("Database tables ready")
    
    # Pre-load embedding model
    from .services.embedding import embedding_service
    _ = embedding_service  # Force initialization
    log.info("Embedding model loaded")

    yield

    log.info("Shutdown complete")


app = FastAPI(
    title="SmartSearch AI API",
    description="Conversational product search for WooCommerce stores",
    version="1.0.0",
    lifespan=lifespan
)

# CORS — wildcard by default; restrict via CORS_ORIGINS env var in production
_cors_origins = (
    [o.strip() for o in settings.cors_origins.split(",")]
    if settings.cors_origins.strip() != "*"
    else ["*"]
)
app.add_middleware(
    CORSMiddleware,
    allow_origins=_cors_origins,
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.middleware("http")
async def log_request_timing(request: Request, call_next):
    start = time.perf_counter()
    try:
        response = await call_next(request)
        return response
    finally:
        elapsed_ms = (time.perf_counter() - start) * 1000
        logging.getLogger("smartsearch.http").info(
            "%s %s %.1fms", request.method, request.url.path, elapsed_ms
        )

# Routers
app.include_router(search.router, prefix=settings.api_prefix)
app.include_router(products.router, prefix=settings.api_prefix)
app.include_router(tracking.router, prefix=settings.api_prefix)
app.include_router(admin.router, prefix=settings.api_prefix)


@app.get("/health")
async def health_check():
    return {"status": "healthy", "version": "1.0.0"}


@app.get(f"{settings.api_prefix}/health")
async def health_check_v1():
    """Same as /health — WordPress plugin Test Connection uses the /v1/ base URL."""
    return {"status": "healthy", "version": "1.0.0"}


@app.get("/")
async def root():
    return {
        "name": "SmartSearch AI API",
        "version": "1.0.0",
        "docs": "/docs"
    }
