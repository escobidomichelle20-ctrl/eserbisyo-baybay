(function () {
    'use strict';

    async function apiRequest(path, options) {
        const response = await fetch('/eserbisyo/api/index.php' + path, Object.assign({
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }, options || {}));
        const data = await response.json();
        if (!response.ok) {
            throw new Error(data.message || 'API request failed.');
        }
        return data;
    }

    window.eserbisyoApi = {
        get: function (path) {
            return apiRequest(path, { method: 'GET' });
        },
        post: function (path, body) {
            return apiRequest(path, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            });
        },
        patch: function (path, body) {
            return apiRequest(path, {
                method: 'PATCH',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            });
        }
    };
}());
