from fastapi import APIRouter, Depends, HTTPException
from pydantic import BaseModel
from typing import Optional
from sqlalchemy.orm import Session

from ..database import get_db
from ..models import Tenant
from ..utils.auth import get_tenant, check_rate_limit
from ..services.intent_parser import intent_parser
from ..services.embedding import embedding_service
from ..services.vector_search import vector_search
from ..services.cache import cache_service

router = APIRouter(prefix="/search", tags=["Search"])


class SearchRequest(BaseModel):
    query: str
    limit: int = 8
    in_stock_only: bool = True


class SearchResponse(BaseModel):
    results: list
    total: int
    parsed_intent: dict
    from_cache: bool


@router.post("", response_model=SearchResponse)
async def search_products(
    request: SearchRequest,
    tenant: Tenant = Depends(check_rate_limit),
    db: Session = Depends(get_db)
):
    """
    Search products using natural language query.
    
    Examples:
    - "red dress under 1500 for wedding"
    - "birthday gift for mom"
    - "men's formal shirt below 2000"
    """
    query = request.query.strip()
    
    if not query:
        raise HTTPException(status_code=400, detail="Query cannot be empty")
    
    if len(query) > 500:
        raise HTTPException(status_code=400, detail="Query too long (max 500 characters)")
    
    # Check cache first
    cached = cache_service.get(tenant.id, query)
    if cached:
        return SearchResponse(
            results=cached['results'],
            total=cached['total'],
            parsed_intent=cached['parsed_intent'],
            from_cache=True
        )
    
    # Parse intent (rule-based, no LLM)
    intent = intent_parser.parse(query)
    
    # Generate query embedding
    query_vector = embedding_service.embed_text(query)
    
    # Search vector database
    results = vector_search.search(
        tenant_id=tenant.id,
        query_vector=query_vector,
        price_min=intent.price_min,
        price_max=intent.price_max,
        in_stock_only=request.in_stock_only,
        limit=request.limit
    )
    
    # Boost results that match extracted filters
    results = _rerank_results(results, intent)
    
    # Prepare response
    parsed_intent_dict = {
        "colors": intent.colors,
        "occasions": intent.occasions,
        "categories": intent.categories,
        "gender": intent.gender,
        "price_min": intent.price_min,
        "price_max": intent.price_max,
    }
    
    response_data = {
        "results": results,
        "total": len(results),
        "parsed_intent": parsed_intent_dict
    }
    
    # Cache the result
    cache_service.set(tenant.id, query, response_data)
    
    # Increment query count
    tenant.queries_this_month += 1
    db.commit()
    
    return SearchResponse(
        results=results,
        total=len(results),
        parsed_intent=parsed_intent_dict,
        from_cache=False
    )


def _rerank_results(results: list, intent) -> list:
    """Boost results that match extracted filters."""
    for result in results:
        boost = 0
        
        # Color match boost
        if intent.colors:
            result_colors = result.get('attributes', {}).get('color', [])
            if isinstance(result_colors, str):
                result_colors = [result_colors.lower()]
            else:
                result_colors = [c.lower() for c in result_colors]
            
            if any(c in result_colors for c in intent.colors):
                boost += 0.1
        
        # Category match boost
        if intent.categories:
            result_cats = [c.lower() for c in result.get('categories', [])]
            if any(c in result_cats for c in intent.categories):
                boost += 0.1
        
        result['relevance_score'] = min(1.0, result['relevance_score'] + boost)
    
    # Re-sort by boosted score
    results.sort(key=lambda x: x['relevance_score'], reverse=True)
    
    return results
