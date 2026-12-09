/* Developed with the assistance of AI. */
/**
 * Buscar paciente (MPI): opens a PAIO chart from "Abrir" or after "Importar".
 * Inside the OpenEMR tab frame the chart opens in the patient tab ("pat"), as
 * the core patient finder does; outside it the page navigates to the chart.
 * The URL comes from data-url, rendered by the server. No framework.
 */
(function () {
    'use strict';
    if (window.__paioDorMpiInit) {
        return;
    }
    window.__paioDorMpiInit = true;

    function openChart(url) {
        if (!url) {
            return;
        }
        var main = window.top;
        if (main && typeof main.navigateTab === 'function' && typeof main.activateTabByName === 'function') {
            if (typeof main.restoreSession === 'function') {
                main.restoreSession();
            }
            main.navigateTab(url, 'pat', function () {
                main.activateTabByName('pat', true);
            });
            return;
        }
        window.location.href = url;
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.paio-dor-open-chart');
        if (button) {
            event.preventDefault();
            openChart(button.getAttribute('data-url'));
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        var auto = document.querySelector('.paio-dor-open-chart[data-auto-open="1"]');
        if (auto) {
            openChart(auto.getAttribute('data-url'));
        }
    });
})();
