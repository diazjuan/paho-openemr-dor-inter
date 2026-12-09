/* Developed with the assistance of AI. */
/**
 * Inicio: fills the connection badge from connection_status.php.
 * Reads window.paioDorHome {statusUrl, csrf, failText}. No framework.
 */
(function () {
    'use strict';
    if (window.__paioDorHomeInit) {
        return;
    }
    window.__paioDorHomeInit = true;

    function setBadge(badge, ok, text, title) {
        badge.classList.remove('is-pending', 'is-ok', 'is-error');
        badge.classList.add(ok ? 'is-ok' : 'is-error');
        badge.textContent = text;
        badge.title = title || '';
    }

    function load() {
        var cfg = window.paioDorHome;
        var badge = document.getElementById('paio-dor-status');
        if (!cfg || !badge) {
            return;
        }
        var body = new URLSearchParams();
        body.append('csrf_token_form', cfg.csrf);
        fetch(cfg.statusUrl, {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function (response) { return response.json(); })
            .then(function (data) {
                setBadge(badge, !!data.ok, data.badge || cfg.failText, [data.title, data.detail].filter(Boolean).join('. '));
            })
            .catch(function () { setBadge(badge, false, cfg.failText, ''); });
    }

    document.addEventListener('DOMContentLoaded', load);
}());
