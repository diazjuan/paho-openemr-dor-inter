/* Developed with the assistance of AI. */
/**
 * Publicar (issue 11): the first submit of the form disables the button and
 * shows the sending note; any further submit of the same page is cancelled,
 * so a double click sends one request. The server also refuses a reused
 * form key, which covers requests that bypass this script.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */
(function () {
    'use strict';
    if (window.__paioDorPublishInit) {
        return;
    }
    window.__paioDorPublishInit = true;

    var form = document.getElementById('paio-dor-publish-form');
    if (!form) {
        return;
    }
    var button = document.getElementById('paio-dor-ips-publish');
    var note = document.getElementById('paio-dor-ips-publish-note');
    form.addEventListener('submit', function (event) {
        if (form.getAttribute('data-sent') === '1') {
            event.preventDefault();
            return;
        }
        form.setAttribute('data-sent', '1');
        if (note && window.paioDorIps) {
            note.textContent = window.paioDorIps.publishPending;
        }
        // Disabled after the submit event so the browser still sends this request.
        window.setTimeout(function () {
            if (button) {
                button.disabled = true;
            }
        }, 0);
    });
})();
