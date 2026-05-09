/**
 * SmartSearch AI Widget
 * Vanilla JS - No dependencies
 */

(function() {
    'use strict';

    // Configuration (injected by WordPress)
    const config = window.SmartSearchConfig || {};
    
    // State
    let isOpen = false;
    let isLoading = false;
    let sessionId = '';
    let results = [];
    let widgetOpenedAt = 0;
    let lastSearchQuery = '';
    
    // Elements
    let widget, fab, panel, input, resultsContainer, closeBtn;

    // Initialize
    function init() {
        if (!config.apiKey || !config.apiUrl) {
            console.warn('SmartSearch: Missing configuration');
            return;
        }
        
        // Generate session ID
        sessionId = localStorage.getItem('ss_session_id');
        if (!sessionId) {
            sessionId = generateId();
            localStorage.setItem('ss_session_id', sessionId);
        }
        
        // Inject styles
        injectStyles();
        
        // Create widget
        createWidget();
        
        // Bind events
        bindEvents();
    }

    // Generate unique ID
    function generateId() {
        return 'ss_' + Math.random().toString(36).substr(2, 9) + Date.now().toString(36);
    }

    // Inject CSS
    function injectStyles() {
        const isInline = config.position === 'inline';
        const panelAlign = config.position === 'bottom-left' ? 'left: 0;' : 'right: 0;';
        const fabCorner = config.position === 'bottom-left' ? 'left: 20px;' : 'right: 20px;';

        const layoutCss = isInline ? `
            #smartsearch-widget {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                font-size: 14px;
                line-height: 1.5;
                position: relative;
                z-index: 1;
                width: 100%;
                max-width: 440px;
                margin: 12px auto;
            }
            #smartsearch-fab {
                width: 100%;
                height: 48px;
                border-radius: 10px;
                background: ${config.color || '#6B4EFF'};
                border: none;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.12);
                transition: transform 0.2s, box-shadow 0.2s;
            }
            #smartsearch-fab:hover {
                transform: translateY(-1px);
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            }
            #smartsearch-fab svg {
                width: 22px;
                height: 22px;
                fill: white;
            }
            #smartsearch-panel {
                display: none;
                position: relative;
                bottom: auto;
                left: auto;
                right: auto;
                width: 100%;
                max-width: 100%;
                margin-top: 12px;
                background: white;
                border-radius: 16px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.12);
                overflow: hidden;
            }
            #smartsearch-panel.open {
                display: block;
                animation: ssSlideUp 0.25s ease;
            }
        ` : `
            #smartsearch-widget {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                font-size: 14px;
                line-height: 1.5;
                position: fixed;
                z-index: 999999;
                ${fabCorner}
                bottom: 20px;
            }
            #smartsearch-fab {
                width: 56px;
                height: 56px;
                border-radius: 50%;
                background: ${config.color || '#6B4EFF'};
                border: none;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                transition: transform 0.2s, box-shadow 0.2s;
            }
            #smartsearch-fab:hover {
                transform: scale(1.05);
                box-shadow: 0 6px 16px rgba(0,0,0,0.2);
            }
            #smartsearch-fab svg {
                width: 24px;
                height: 24px;
                fill: white;
            }
            #smartsearch-panel {
                display: none;
                position: absolute;
                bottom: 70px;
                ${panelAlign}
                width: 380px;
                max-width: calc(100vw - 40px);
                background: white;
                border-radius: 16px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.15);
                overflow: hidden;
            }
            #smartsearch-panel.open {
                display: block;
                animation: ssSlideUp 0.25s ease;
            }
        `;

        const css = layoutCss + `
            
            @keyframes ssSlideUp {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
            
            .ss-header {
                background: ${config.color || '#6B4EFF'};
                color: white;
                padding: 16px 20px;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            
            .ss-header h3 {
                margin: 0;
                font-size: 16px;
                font-weight: 600;
            }
            
            .ss-close {
                background: none;
                border: none;
                color: white;
                cursor: pointer;
                padding: 4px;
                display: flex;
                opacity: 0.8;
            }
            
            .ss-close:hover {
                opacity: 1;
            }
            
            .ss-body {
                padding: 16px;
            }
            
            .ss-input-wrap {
                position: relative;
            }
            
            .ss-input {
                width: 100%;
                padding: 12px 16px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
                outline: none;
                transition: border-color 0.2s;
                box-sizing: border-box;
            }
            
            .ss-input:focus {
                border-color: ${config.color || '#6B4EFF'};
            }
            
            .ss-suggestions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
                margin-top: 12px;
            }
            
            .ss-suggestion {
                background: #f5f5f5;
                border: none;
                padding: 6px 12px;
                border-radius: 16px;
                font-size: 12px;
                color: #666;
                cursor: pointer;
                transition: background 0.2s;
            }
            
            .ss-suggestion:hover {
                background: #e8e8e8;
            }
            
            .ss-results {
                margin-top: 16px;
                max-height: 400px;
                overflow-y: auto;
            }
            
            .ss-loading {
                text-align: center;
                padding: 20px;
                color: #999;
            }
            
            .ss-spinner {
                width: 24px;
                height: 24px;
                border: 3px solid #f0f0f0;
                border-top-color: ${config.color || '#6B4EFF'};
                border-radius: 50%;
                animation: ssSpin 0.8s linear infinite;
                margin: 0 auto 10px;
            }
            
            @keyframes ssSpin {
                to { transform: rotate(360deg); }
            }
            
            .ss-no-results {
                text-align: center;
                padding: 30px 20px;
                color: #666;
            }
            
            .ss-product {
                display: flex;
                gap: 12px;
                padding: 12px;
                border-radius: 8px;
                cursor: pointer;
                transition: background 0.2s;
                text-decoration: none;
                color: inherit;
            }
            
            .ss-product:hover {
                background: #f8f8f8;
            }
            
            .ss-product-image {
                width: 64px;
                height: 64px;
                object-fit: cover;
                border-radius: 8px;
                background: #f5f5f5;
            }
            
            .ss-product-info {
                flex: 1;
                min-width: 0;
            }
            
            .ss-product-name {
                font-weight: 500;
                margin: 0 0 4px 0;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }
            
            .ss-product-price {
                font-size: 14px;
            }
            
            .ss-price-current {
                font-weight: 600;
                color: ${config.color || '#6B4EFF'};
            }
            
            .ss-price-original {
                text-decoration: line-through;
                color: #999;
                font-size: 12px;
                margin-left: 6px;
            }
            
            .ss-product-stock {
                font-size: 11px;
                color: #00a32a;
                margin-top: 4px;
            }
            
            .ss-add-to-cart {
                background: ${config.color || '#6B4EFF'};
                color: white;
                border: none;
                padding: 6px 12px;
                border-radius: 4px;
                font-size: 12px;
                cursor: pointer;
                white-space: nowrap;
                transition: opacity 0.2s;
            }
            
            .ss-add-to-cart:hover {
                opacity: 0.9;
            }
            
            .ss-add-to-cart:disabled {
                opacity: 0.5;
                cursor: not-allowed;
            }
            
            .ss-powered {
                text-align: center;
                padding: 12px;
                font-size: 11px;
                color: #999;
                border-top: 1px solid #f0f0f0;
            }
            
            .ss-powered a {
                color: #666;
                text-decoration: none;
            }
            
            @media (max-width: 480px) {
                #smartsearch-widget:not(.smartsearch-inline) #smartsearch-panel {
                    width: calc(100vw - 40px);
                    bottom: 80px;
                }
                .ss-results {
                    max-height: 300px;
                }
            }
        `;
        
        const style = document.createElement('style');
        style.textContent = css;
        document.head.appendChild(style);
    }

    // Create widget HTML
    function createWidget() {
        widget = document.createElement('div');
        widget.id = 'smartsearch-widget';
        if (config.position === 'inline') {
            widget.classList.add('smartsearch-inline');
        }
        
        widget.innerHTML = `
            <button id="smartsearch-fab" aria-label="Search products">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 0 0 1.48-5.34c-.47-2.78-2.79-5-5.59-5.34a6.505 6.505 0 0 0-7.27 7.27c.34 2.8 2.56 5.12 5.34 5.59a6.5 6.5 0 0 0 5.34-1.48l.27.28v.79l4.25 4.25c.41.41 1.08.41 1.49 0 .41-.41.41-1.08 0-1.49L15.5 14zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
                </svg>
            </button>
            
            <div id="smartsearch-panel">
                <div class="ss-header">
                    <h3>${config.title || 'Find Products'}</h3>
                    <button class="ss-close" aria-label="Close">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/>
                        </svg>
                    </button>
                </div>
                
                <div class="ss-body">
                    <div class="ss-input-wrap">
                        <input type="text" 
                               class="ss-input" 
                               placeholder="${config.placeholder || 'What are you looking for?'}"
                               autocomplete="off">
                    </div>
                    
                    <div class="ss-suggestions">
                        <button class="ss-suggestion">Show bestsellers</button>
                        <button class="ss-suggestion">Under ${config.currency}1000</button>
                        <button class="ss-suggestion">New arrivals</button>
                    </div>
                    
                    <div class="ss-results"></div>
                </div>
                
                <div class="ss-powered">
                    Powered by <a href="https://yoursite.com" target="_blank" rel="noopener noreferrer">SmartSearch AI</a>
                </div>
            </div>
        `;
        
        // Insert into root container or body
        const root = document.getElementById('smartsearch-widget-root');
        if (root) {
            root.appendChild(widget);
        } else {
            document.body.appendChild(widget);
        }
        
        // Get element references
        fab = widget.querySelector('#smartsearch-fab');
        panel = widget.querySelector('#smartsearch-panel');
        input = widget.querySelector('.ss-input');
        resultsContainer = widget.querySelector('.ss-results');
        closeBtn = widget.querySelector('.ss-close');
    }

    // Bind events
    function bindEvents() {
        // FAB click
        fab.addEventListener('click', toggleWidget);
        
        // Close button
        closeBtn.addEventListener('click', closeWidget);
        
        // Click outside to close
        document.addEventListener('click', function(e) {
            if (isOpen && !widget.contains(e.target)) {
                closeWidget();
            }
        });
        
        // Input
        let debounceTimer;
        input.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function() {
                if (input.value.trim().length >= 2) {
                    search(input.value.trim());
                }
            }, 300);
        });
        
        // Enter key
        input.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && input.value.trim().length >= 2) {
                search(input.value.trim());
            }
        });
        
        // Suggestions
        widget.querySelectorAll('.ss-suggestion').forEach(function(btn) {
            btn.addEventListener('click', function() {
                input.value = this.textContent;
                search(this.textContent);
            });
        });
    }

    // Toggle widget
    function toggleWidget() {
        if (isOpen) {
            closeWidget();
        } else {
            openWidget();
        }
    }

    // Open widget
    function openWidget() {
        isOpen = true;
        widgetOpenedAt = Date.now();
        panel.classList.add('open');
        input.focus();
        trackEvent('widget_open');
    }

    // Close widget
    function closeWidget() {
        isOpen = false;
        panel.classList.remove('open');
        var elapsed = widgetOpenedAt ? Math.round((Date.now() - widgetOpenedAt) / 1000) : 0;
        trackEvent('widget_close', { duration_seconds: elapsed });
        widgetOpenedAt = 0;
    }

    // Search
    function search(query) {
        if (isLoading) return;
        
        lastSearchQuery = query;
        isLoading = true;
        resultsContainer.innerHTML = `
            <div class="ss-loading">
                <div class="ss-spinner"></div>
                <div>Searching...</div>
            </div>
        `;
        
        trackEvent('query_sent', { query: query });
        
        fetch(config.apiUrl + 'search', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-API-Key': config.apiKey
            },
            body: JSON.stringify({
                query: query,
                limit: 8
            })
        })
        .then(function(response) {
            if (!response.ok) throw new Error('Search failed');
            return response.json();
        })
        .then(function(data) {
            isLoading = false;
            results = data.results || [];
            renderResults();
        })
        .catch(function(error) {
            isLoading = false;
            resultsContainer.innerHTML = `
                <div class="ss-no-results">
                    <p>Something went wrong. Please try again.</p>
                </div>
            `;
        });
    }

    // Render results
    function renderResults() {
        if (results.length === 0) {
            if (lastSearchQuery) {
                trackEvent('search_no_results', { query: lastSearchQuery });
            }
            resultsContainer.innerHTML = `
                <div class="ss-no-results">
                    <p>No products found. Try a different search.</p>
                </div>
            `;
            return;
        }
        
        let html = '';
        results.forEach(function(product, index) {
            const priceHtml = product.sale_price && product.sale_price < product.price
                ? `<span class="ss-price-current">${config.currency}${formatPrice(product.sale_price)}</span>
                   <span class="ss-price-original">${config.currency}${formatPrice(product.price)}</span>`
                : `<span class="ss-price-current">${config.currency}${formatPrice(product.price)}</span>`;
            
            html += `
                <div class="ss-product" data-product-id="${product.product_id}" data-position="${index}">
                    <img src="${product.image_url || ''}" 
                         alt="${escapeHtml(product.name)}" 
                         class="ss-product-image"
                         loading="lazy"
                         onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2264%22 height=%2264%22><rect fill=%22%23f5f5f5%22 width=%22100%%22 height=%22100%%22/></svg>'">
                    <div class="ss-product-info">
                        <p class="ss-product-name">${escapeHtml(product.name)}</p>
                        <div class="ss-product-price">${priceHtml}</div>
                        ${product.in_stock ? '<div class="ss-product-stock">In Stock</div>' : ''}
                    </div>
                    <button class="ss-add-to-cart" data-product-id="${product.product_id}" ${!product.in_stock ? 'disabled' : ''}>
                        Add to Cart
                    </button>
                </div>
            `;
        });
        
        resultsContainer.innerHTML = html;
        
        // Bind click events
        resultsContainer.querySelectorAll('.ss-product').forEach(function(el) {
            el.addEventListener('click', function(e) {
                if (e.target.classList.contains('ss-add-to-cart')) return;
                
                const productId = this.dataset.productId;
                const position = this.dataset.position;
                const product = results.find(p => p.product_id == productId);
                
                trackEvent('product_click', { 
                    product_id: productId, 
                    position: parseInt(position) 
                });
                
                if (product && product.product_url) {
                    window.open(product.product_url, '_blank');
                }
            });
        });
        
        // Add to cart buttons
        resultsContainer.querySelectorAll('.ss-add-to-cart').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                addToCart(this.dataset.productId, this);
            });
        });
    }

    // Add to cart
    function addToCart(productId, btn) {
        btn.disabled = true;
        btn.textContent = 'Adding...';
        
        const formData = new FormData();
        formData.append('action', 'smartsearch_add_to_cart');
        formData.append('product_id', productId);
        formData.append('quantity', 1);
        formData.append('nonce', config.nonce);
        
        fetch(config.ajaxUrl, {
            method: 'POST',
            body: formData
        })
        .then(function(response) {
            return response.json();
        })
        .then(function(data) {
            if (data.success) {
                btn.textContent = '✓ Added';
                trackEvent('add_to_cart', { product_id: productId });
                
                // Update cart count if WooCommerce fragment
                if (window.jQuery) {
                    jQuery(document.body).trigger('wc_fragment_refresh');
                }
                
                setTimeout(function() {
                    btn.textContent = 'Add to Cart';
                    btn.disabled = false;
                }, 2000);
            } else {
                btn.textContent = 'Failed';
                setTimeout(function() {
                    btn.textContent = 'Add to Cart';
                    btn.disabled = false;
                }, 2000);
            }
        })
        .catch(function() {
            btn.textContent = 'Failed';
            setTimeout(function() {
                btn.textContent = 'Add to Cart';
                btn.disabled = false;
            }, 2000);
        });
    }

    // Track event
    function trackEvent(eventType, data) {
        data = data || {};
        
        const formData = new FormData();
        formData.append('action', 'smartsearch_track');
        formData.append('event', eventType);
        formData.append('session_id', sessionId);
        formData.append('page', window.location.href);
        formData.append('nonce', config.nonce);
        
        if (data.product_id) formData.append('product_id', data.product_id);
        if (data.query) formData.append('query', data.query);
        if (data.position !== undefined) formData.append('position', data.position);
        if (data.duration_seconds !== undefined) formData.append('duration_seconds', data.duration_seconds);
        
        // Use sendBeacon if available (non-blocking)
        if (navigator.sendBeacon) {
            navigator.sendBeacon(config.ajaxUrl, formData);
        } else {
            fetch(config.ajaxUrl, { method: 'POST', body: formData });
        }
    }

    // Helpers
    function formatPrice(price) {
        var loc = 'en-IN';
        if (config.language === 'gu') loc = 'gu-IN';
        else if (config.language === 'hi') loc = 'hi-IN';
        return parseFloat(price).toLocaleString(loc);
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Initialize when DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
