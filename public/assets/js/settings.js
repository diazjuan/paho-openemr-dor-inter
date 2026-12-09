/* Developed with the assistance of AI. */
/**
 * Configuración: runs "Probar conexión", renders the result panel, and asks
 * for confirmation before "Restaurar valores por defecto" posts the form with
 * restore_group set. Reads window.paioDorSettings {testUrl, csrf, text}. Every value is inserted
 * with textContent, never as HTML, because it can come from the platform.
 */
(function () {
    'use strict';
    if (window.__paioDorSettingsInit) {
        return;
    }
    window.__paioDorSettingsInit = true;

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function issuesTable(issues, text) {
        var table = el('table', 'table table-sm table-bordered mt-2 mb-0');
        var head = el('tr');
        [text.severity, text.code, text.diagnostics, text.expression].forEach(function (h) {
            head.appendChild(el('th', '', h));
        });
        table.appendChild(el('thead')).appendChild(head);
        var body = table.appendChild(el('tbody'));
        issues.forEach(function (issue) {
            var row = el('tr');
            ['severity', 'code', 'diagnostics', 'expression'].forEach(function (k) {
                row.appendChild(el('td', '', issue[k] || ''));
            });
            body.appendChild(row);
        });
        return table;
    }

    function render(panel, data, text) {
        panel.textContent = '';
        var box = el('div', 'alert ' + (data.ok ? 'alert-success' : 'alert-danger'));
        box.appendChild(el('strong', '', data.title || ''));
        if (data.detail) {
            box.appendChild(el('div', '', data.detail));
        }
        if (data.issues && data.issues.length) {
            box.appendChild(issuesTable(data.issues, text));
        }
        panel.appendChild(box);
    }

    function run(button, panel, cfg) {
        button.disabled = true;
        panel.textContent = '';
        panel.appendChild(el('div', 'text-muted', cfg.text.running));
        var body = new URLSearchParams();
        body.append('csrf_token_form', cfg.csrf);
        fetch(cfg.testUrl, {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function (response) { return response.json(); })
            .then(function (data) { render(panel, data, cfg.text); })
            .catch(function () { render(panel, {ok: false, title: cfg.text.failed}, cfg.text); })
            .finally(function () { button.disabled = false; });
    }

    function bindRestore(cfg) {
        var form = document.getElementById('paio-dor-settings');
        var field = document.getElementById('paio-dor-restore-group');
        if (!form || !field) {
            return;
        }
        // A page restored from the back/forward cache keeps the hidden value;
        // clear it so the next plain save does not restore a group.
        window.addEventListener('pageshow', function () { field.value = ''; });
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-paio-dor-restore]');
            if (!button || !window.confirm(cfg.text.restoreConfirm)) {
                return;
            }
            field.value = button.getAttribute('data-paio-dor-restore');
            form.submit();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var cfg = window.paioDorSettings;
        if (cfg) {
            bindRestore(cfg);
        }
        var button = document.getElementById('paio-dor-test');
        var panel = document.getElementById('paio-dor-test-result');
        if (!cfg || !button || !panel) {
            return;
        }
        button.addEventListener('click', function () { run(button, panel, cfg); });
    });
}());
