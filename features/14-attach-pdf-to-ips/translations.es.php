<?php

/**
 * Feature 14-attach-pdf-to-ips Spanish translations (D20). Key: English
 * source, byte for byte. Value: Spanish (Latin American and Spain). Sources
 * already listed by an earlier feature are not repeated.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Settings (features/14-attach-pdf-to-ips/settings.php).
    'Title of the PDF section' => 'Título de la sección PDF',
    'Title of the IPS section that carries the attached PDFs. Default as in the guide laboratory documents.' => 'Título de la sección del IPS que lleva los PDF adjuntos. Por defecto, como en los documentos de laboratorio de la guía.',
    'Maximum PDFs per publication' => 'Máximo de PDF por publicación',
    'Number of PDFs the clinician can attach to one IPS.' => 'Cantidad de PDF que el profesional puede adjuntar a un IPS.',
    'Maximum size of one PDF (KB)' => 'Tamaño máximo de un PDF (KB)',
    'A larger PDF is refused before sending. The file travels in base64, about one third larger.' => 'Un PDF más grande se rechaza antes de enviar. El archivo viaja en base64, alrededor de un tercio más grande.',
    'Maximum size of all PDFs of one publication (KB)' => 'Tamaño máximo de todos los PDF de una publicación (KB)',
    'Sum of the selected PDFs. Above it nothing is sent; the platform or its mediator may refuse large requests.' => 'Suma de los PDF seleccionados. Por encima de este valor no se envía nada; la plataforma o su mediador pueden rechazar solicitudes grandes.',

    // Picker (templates/ips-pdf/_picker.html.twig).
    'Attach chart PDF' => 'Adjuntar PDF de la historia',
    'The chosen PDFs travel inside the IPS in a section of their own.' => 'Los PDF elegidos viajan dentro del IPS en una sección propia.',
    'Limits' => 'Límites',
    'PDF(s)' => 'PDF',
    'per file' => 'por archivo',
    'per publication' => 'por publicación',
    'The patient has no PDF in Documents.' => 'El paciente no tiene PDF en Documentos.',
    'PDF file' => 'Archivo PDF',
    'Over the limit' => 'Supera el límite',
    'Update preview' => 'Actualizar vista previa',

    // Warnings (src/IpsPdf).
    'Attach PDF is checked but no PDF is selected. The IPS is sent without PDF.' => 'La casilla Adjuntar PDF está marcada pero no hay PDF seleccionado. El IPS se envía sin PDF.',
    'Too many PDFs selected for one publication.' => 'Hay demasiados PDF seleccionados para una publicación.',
    'The PDF is not in the patient\'s Documents or you cannot open it.' => 'El PDF no está en los Documentos del paciente o usted no tiene permiso para abrirlo.',
    'The PDF is larger than the limit per file. Nothing is sent until it is removed from the selection.' => 'El PDF supera el límite por archivo. No se envía nada hasta quitarlo de la selección.',
    'The selected PDFs exceed the limit per publication. Nothing is sent until the selection is reduced.' => 'Los PDF seleccionados superan el límite por publicación. No se envía nada hasta reducir la selección.',
    'The PDF could not be read from Documents.' => 'No se pudo leer el PDF desde Documentos.',
    'The file is not a valid PDF.' => 'El archivo no es un PDF válido.',
];
