/* Developed with the assistance of AI. */
/**
 * Publicar IPS (issue 10): author selector submits on change, "Ver JSON"
 * opens the generated document, "Publicar" explains that publishing is not
 * part of this screen yet. Texts come from window.paioDorIps (translated server side).
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */
(function () {
    'use strict';
    if (window.__paioDorIpsInit) {
        return;
    }
    window.__paioDorIpsInit = true;

    var author = document.getElementById('ips-author');
    if (author && author.form) {
        author.addEventListener('change', function () {
            author.form.submit();
        });
    }

    var toggle = document.getElementById('paio-dor-ips-json-toggle');
    var json = document.getElementById('paio-dor-ips-json');
    if (toggle && json) {
        toggle.addEventListener('click', function () {
            json.open = !json.open;
            if (json.open) {
                json.scrollIntoView({behavior: 'smooth', block: 'start'});
            }
        });
    }

    var publish = document.getElementById('paio-dor-ips-publish');
    var note = document.getElementById('paio-dor-ips-publish-note');
    if (publish && note && window.paioDorIps) {
        publish.addEventListener('click', function () {
            note.textContent = window.paioDorIps.publishPending;
        });
    }
})();
