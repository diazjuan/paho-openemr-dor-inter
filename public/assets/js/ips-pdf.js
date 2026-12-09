/* Developed with the assistance of AI. */
/**
 * Publicar IPS, PDF picker (issue 14): the checkbox "Adjuntar PDF de la
 * historia" shows or hides the list of the patient's PDFs. Without script the
 * list follows the server state and "Actualizar vista previa" still works.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */
(function () {
    'use strict';
    if (window.__paioDorIpsPdfInit) {
        return;
    }
    window.__paioDorIpsPdfInit = true;

    var attach = document.getElementById('paio-dor-pdf-attach');
    var files = document.getElementById('paio-dor-pdf-files');
    if (!attach || !files) {
        return;
    }
    attach.addEventListener('change', function () {
        files.hidden = !attach.checked;
    });
}());
