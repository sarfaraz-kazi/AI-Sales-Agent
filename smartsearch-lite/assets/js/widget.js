(function() {
    'use strict';

    const config = window.SmartSearchConfig || {};
    let isOpen = false;
    let isLoading = false;
    let sessionId = localStorage.getItem('ss_sid') || generateId();
    localStorage.setItem('ss_sid', sessionId);

    function generateId() {
        return 'ss_' + Math.random().toString(36).substr(2, 9);
    }

    function escapeHtml(t) {
        if (t == null || t === '') {
            return '';
        }
        const d = document.createElement('div');
        d.textContent = String(t);
        return d.innerHTML;
    }

    function getQuickChipLabels() {
        var chips = config.quickChips;
        if (Array.isArray(chips) && chips.length) {
            return chips.map(function (x) {
                return String(x).trim();
            }).filter(Boolean);
        }
        var cur = config.currency != null ? String(config.currency) : '₹';
        return ['Under ' + cur + '1000', 'New arrivals', 'On sale'];
    }

    function buildQuickChipsHtml() {
        var labels = getQuickChipLabels();
        if (!labels.length) {
            return { html: '', show: false };
        }
        var html = labels.map(function (label) {
            return '<button type="button" class="ss-chip">' + label + '</button>';
        }).join('');
        return { html: html, show: true };
    }

    function init() {
        injectStyles();
        createWidget();
        bindEvents();
    }

    function injectStyles() {
        const css = `
            #smartsearch-widget {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                font-size: 14px;
                position: fixed;
                z-index: 999999;
                ${config.position === 'bottom-left' ? 'left: 20px;' : 'right: 20px;'}
                bottom: 20px;
            }
            
            .ss-fab {
                width: 56px;
                height: 56px;
                border-radius: 50%;
                background: ${config.color};
                border: none;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                transition: transform 0.2s;
            }
            
            .ss-fab:hover { transform: scale(1.05); }
            .ss-fab svg { width: 24px; height: 24px; fill: white; }
            
            .ss-panel {
                display: none;
                position: absolute;
                bottom: 70px;
                ${config.position === 'bottom-left' ? 'left: 0;' : 'right: 0;'}
                width: 380px;
                max-width: calc(100vw - 40px);
                background: white;
                border-radius: 16px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.15);
                overflow: hidden;
            }
            
            .ss-panel.open {
                display: block;
                animation: ssSlide 0.25s ease;
            }
            
            @keyframes ssSlide {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
            
            .ss-header {
                background: ${config.color};
                color: white;
                padding: 16px 20px;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            
            .ss-header h3 { margin: 0; font-size: 16px; }
            
            .ss-close {
                background: none;
                border: none;
                color: white;
                cursor: pointer;
                padding: 4px;
                opacity: 0.8;
            }
            
            .ss-close:hover { opacity: 1; }
            
            .ss-body { padding: 16px; }
            
            .ss-input {
                width: 100%;
                padding: 12px 16px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
                outline: none;
                box-sizing: border-box;
            }
            
            .ss-input:focus { border-color: ${config.color}; }
            
            .ss-suggestions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
                margin-top: 12px;
            }
            
            .ss-chip {
                background: #f5f5f5;
                border: none;
                padding: 6px 12px;
                border-radius: 16px;
                font-size: 12px;
                cursor: pointer;
            }
            
            .ss-chip:hover { background: #eee; }
            
            .ss-results {
                margin-top: 16px;
                max-height: 350px;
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
                border-top-color: ${config.color};
                border-radius: 50%;
                animation: spin 0.8s linear infinite;
                margin: 0 auto 10px;
            }
            
            @keyframes spin { to { transform: rotate(360deg); } }
            
            .ss-empty {
                text-align: center;
                padding: 30px;
                color: #666;
            }
            
            .ss-product {
                display: flex;
                gap: 12px;
                padding: 12px;
                border-radius: 8px;
                cursor: pointer;
                text-decoration: none;
                color: inherit;
            }
            
            .ss-product:hover { background: #f8f8f8; }
            
            .ss-product-img {
                width: 64px;
                height: 64px;
                object-fit: cover;
                border-radius: 8px;
                background: #f5f5f5;
            }
            
            .ss-product-info { flex: 1; min-width: 0; }
            
            .ss-product-name {
                font-weight: 500;
                margin: 0 0 4px;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }
            
            .ss-price { font-weight: 600; color: ${config.color}; }
            .ss-price-old { text-decoration: line-through; color: #999; font-size: 12px; margin-left: 6px; }
            
            @media (max-width: 480px) {
                .ss-panel { width: calc(100vw - 40px); }
                .ss-results { max-height: 280px; }
            }
        `;
        
        const style = document.createElement('style');
        style.textContent = css;
        document.head.appendChild(style);
    }

    function createWidget() {
        const widget = document.createElement('div');
        widget.id = 'smartsearch-widget';
        const chips = buildQuickChipsHtml();
        const suggStyle = chips.show ? 'display:flex' : 'display:none';
        const titleSafe = escapeHtml(config.title);
        const placeholderSafe = escapeHtml(config.placeholder);
        widget.innerHTML = `
            <button class="ss-fab" aria-label="Search">
                <svg viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 0 0 1.48-5.34c-.47-2.78-2.79-5-5.59-5.34a6.505 6.505 0 0 0-7.27 7.27c.34 2.8 2.56 5.12 5.34 5.59a6.5 6.5 0 0 0 5.34-1.48l.27.28v.79l4.25 4.25c.41.41 1.08.41 1.49 0 .41-.41.41-1.08 0-1.49L15.5 14zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>
            </button>
            <div class="ss-panel">
                <div class="ss-header">
                    <h3>${titleSafe}</h3>
                    <button type="button" class="ss-close">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
                    </button>
                </div>
                <div class="ss-body">
                    <input type="text" class="ss-input" placeholder="${placeholderSafe}">
                    <div class="ss-suggestions" style="${suggStyle}">
                        ${chips.html}
                    </div>
                    <div class="ss-results"></div>
                </div>
            </div>
        `;
        
        const root = document.getElementById('smartsearch-root');
        if (root) {
            root.appendChild(widget);
        } else {
            document.body.appendChild(widget);
        }
    }

    function bindEvents() {
        const widget = document.getElementById('smartsearch-widget');
        const fab = widget.querySelector('.ss-fab');
        const panel = widget.querySelector('.ss-panel');
        const close = widget.querySelector('.ss-close');
        const input = widget.querySelector('.ss-input');
        const results = widget.querySelector('.ss-results');
        const chips = widget.querySelectorAll('.ss-chip');

        fab.addEventListener('click', () => {
            isOpen = !isOpen;
            panel.classList.toggle('open', isOpen);
            if (isOpen) {
                input.focus();
                track('widget_open');
            } else {
                track('widget_close');
            }
        });

        close.addEventListener('click', () => {
            isOpen = false;
            panel.classList.remove('open');
            track('widget_close');
        });

        document.addEventListener('click', (e) => {
            if (isOpen && !widget.contains(e.target)) {
                isOpen = false;
                panel.classList.remove('open');
            }
        });

        let debounce;
        input.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(() => {
                if (input.value.trim().length >= 2) {
                    search(input.value.trim());
                }
            }, 300);
        });

        input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && input.value.trim().length >= 2) {
                search(input.value.trim());
            }
        });

        chips.forEach(chip => {
            chip.addEventListener('click', () => {
                input.value = chip.textContent;
                search(chip.textContent);
            });
        });
    }

    function search(query) {
        if (isLoading) return;
        isLoading = true;

        const results = document.querySelector('.ss-results');
        results.innerHTML = '<div class="ss-loading"><div class="ss-spinner"></div>Searching...</div>';

        const isPro    = config.mode === 'pro';
        const url      = isPro ? config.apiUrl + 'search' : config.restUrl + 'search';
        const headers  = isPro
            ? { 'Content-Type': 'application/json', 'X-API-Key': config.apiKey }
            : { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce };

        fetch(url, {
            method: 'POST',
            headers,
            body: JSON.stringify({ query, limit: 8 })
        })
        .then(async r => {
            const data = await r.json().catch(() => ({}));
            if (!r.ok || data.code) {
                const msg = (data.message && String(data.message)) || 'Search could not complete. Refresh the page and try again.';
                throw new Error(msg);
            }
            return data;
        })
        .then(data => {
            isLoading = false;
            const total = data.total != null ? data.total : (data.results || []).length;
            track('search', { query, results_count: total });
            renderResults(data.results || []);
        })
        .catch((err) => {
            isLoading = false;
            const msg = err && err.message ? err.message : 'Something went wrong. Try again.';
            results.innerHTML = '<div class="ss-empty">' + escapeHtml(msg) + '</div>';
        });
    }

    function renderResults(products) {
        const results = document.querySelector('.ss-results');
        
        if (!products.length) {
            results.innerHTML = '<div class="ss-empty">No products found. Try different words.</div>';
            return;
        }

        results.innerHTML = products.map(p => {
            const priceHtml = p.sale_price && p.sale_price < p.price
                ? `<span class="ss-price">${config.currency}${formatNum(p.sale_price)}</span><span class="ss-price-old">${config.currency}${formatNum(p.price)}</span>`
                : `<span class="ss-price">${config.currency}${formatNum(p.price)}</span>`;
            
            return `
                <a href="${p.product_url}" class="ss-product" data-id="${p.id}" target="_blank">
                    <img src="${p.image_url || ''}" alt="" class="ss-product-img" loading="lazy">
                    <div class="ss-product-info">
                        <p class="ss-product-name">${escapeHtml(p.name)}</p>
                        <div>${priceHtml}</div>
                    </div>
                </a>
            `;
        }).join('');

        results.querySelectorAll('.ss-product').forEach(el => {
            el.addEventListener('click', () => {
                track('click', { product_id: el.dataset.id });
            });
        });
    }

    function track(event, data = {}) {
        const body  = JSON.stringify({ event, session_id: sessionId, ...data });
        const isPro = config.mode === 'pro';
        if (isPro && config.apiUrl && config.apiKey) {
            fetch(config.apiUrl + 'track', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-API-Key': config.apiKey },
                body,
                keepalive: true,
            }).catch(() => {});
        } else {
            fetch(config.restUrl + 'track', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
                body,
                keepalive: true,
                credentials: 'same-origin',
            }).catch(() => {});
        }
    }

    function formatNum(n) {
        return parseFloat(n).toLocaleString('en-IN');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
