/* Developed with the assistance of AI. */
/**
 * Buscar paciente (MPI) form: "Más filtros" / "Menos filtros" toggle.
 * The panel starts open when the server saw one of its fields filled, so a
 * filter in use is never hidden. Labels come from data-more and data-less,
 * rendered translated by the server. No framework.
 */
(function () {
    'use strict';
    if (window.__paioDorMpiSearchInit) {
        return;
    }
    window.__paioDorMpiSearchInit = true;

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('#paio-dor-more-toggle');
        if (!toggle) {
            return;
        }
        var panel = document.getElementById('paio-dor-more-filters');
        if (!panel) {
            return;
        }
        var open = panel.hasAttribute('hidden');
        if (open) {
            panel.removeAttribute('hidden');
        } else {
            panel.setAttribute('hidden', '');
        }
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.textContent = toggle.getAttribute(open ? 'data-less' : 'data-more');
    });
})();
