/* Developed with the assistance of AI. */
/**
 * Mapeo ATC page behaviour: confirm before deleting a row, and fill the ATC
 * name from the loaded code list when the code is picked and the name is
 * blank. Texts come from window.paioDorAtc (translated server side).
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */
(function () {
    'use strict';
    if (window.__paioDorAtcInit) {
        return;
    }
    window.__paioDorAtcInit = true;
    var text = window.paioDorAtc || {};

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form.classList && form.classList.contains('paio-dor-atc-delete') && !window.confirm(text.confirmDelete || '')) {
            event.preventDefault();
        }
    });

    var codeInput = document.getElementById('atc-code');
    var displayInput = document.getElementById('atc-display');
    var list = document.getElementById('atc-code-list');
    if (!codeInput || !displayInput || !list) {
        return;
    }
    codeInput.addEventListener('change', function () {
        var code = codeInput.value.trim().toUpperCase();
        codeInput.value = code;
        if (displayInput.value.trim() !== '') {
            return;
        }
        var options = list.options;
        for (var i = 0; i < options.length; i++) {
            if (options[i].value === code) {
                displayInput.value = options[i].getAttribute('data-text') || '';
                return;
            }
        }
    });
}());
