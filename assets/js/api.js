/**
 * Reusable Client Storefront API Client (JavaScript)
 *
 * Routes all frontend & admin calls to inbuilt local PHP + MySQL API (api/local.php)
 * with zero external REST API dependency.
 */

if (typeof window.StoreApi === 'undefined') {
    window.StoreApi = (function() {
        let _apiUrl = '/ponnostack-frontend/api/local.php';
        let _storeUuid = 'ponnostack-local-store';
        let _token = localStorage.getItem('store_token') || '';

        return {
            init: function(config) {
                if (config && config.apiUrl) _apiUrl = config.apiUrl.replace(/\/+$/, '');
                if (config && config.storeUuid) _storeUuid = config.storeUuid;
                if (config && config.token) _token = config.token;
            },

            setToken: function(token) {
                _token = token;
                if (token) {
                    localStorage.setItem('store_token', token);
                } else {
                    localStorage.removeItem('store_token');
                }
            },

            getToken: function() {
                return _token || localStorage.getItem('store_token') || '';
            },

            getStoreUuid: function() {
                return _storeUuid;
            },

            request: async function(method, endpoint, data = null) {
                const upperMethod = method.toUpperCase();
                const cleanEndpoint = String(endpoint || '').replace(/^\/+/, '');

                // Split any inline query string in endpoint (e.g. "categories?store=...")
                const [epPath, epQuery] = cleanEndpoint.split('?');
                const qs = new URLSearchParams(epQuery || '');
                qs.set('endpoint', epPath);

                if (data && upperMethod === 'GET') {
                    Object.entries(data).forEach(([k, v]) => {
                        if (v !== null && v !== undefined) qs.set(k, String(v));
                    });
                }

                const url = _apiUrl.includes('.php')
                    ? `${_apiUrl}?${qs.toString()}`
                    : `${_apiUrl}/${cleanEndpoint}`;

                const headers = {
                    'Accept': 'application/json'
                };

                if (_storeUuid) {
                    headers['X-Store-UUID'] = _storeUuid;
                    headers['X-Tenant-UUID'] = _storeUuid;
                }

                const token = this.getToken();
                if (token) {
                    headers['Authorization'] = `Bearer ${token}`;
                }

                const options = {
                    method: upperMethod,
                    headers: headers
                };

                if (data && (['POST', 'PUT', 'PATCH'].includes(upperMethod))) {
                    if (data instanceof FormData) {
                        options.body = data;
                    } else {
                        headers['Content-Type'] = 'application/json';
                        options.body = JSON.stringify(data);
                    }
                }

                try {
                    const response = await fetch(url, options);
                    const json = await response.json();
                    return {
                        status: response.status,
                        ok: response.ok,
                        ...json
                    };
                } catch (err) {
                    console.error(`StoreApi Error [${upperMethod} ${endpoint}]:`, err);
                    return {
                        success: false,
                        message: 'লোকাল সার্ভার যোগাযোগে সমস্যা হয়েছে।',
                        error: err.message
                    };
                }
            },

            get: function(endpoint, params = null) {
                return this.request('GET', endpoint, params);
            },

            post: function(endpoint, body = null) {
                return this.request('POST', endpoint, body);
            },

            put: function(endpoint, body = null) {
                return this.request('PUT', endpoint, body);
            },

            delete: function(endpoint) {
                return this.request('DELETE', endpoint);
            }
        };
    })();
}
var StoreApi = window.StoreApi;
