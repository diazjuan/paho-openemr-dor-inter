<?php

/**
 * Feature 13-republish Spanish translations (D20). Key: English source, byte
 * for byte. Value: Spanish (Latin American and Spain).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Settings (features/13-republish/settings.php).
    'Republish behaviour' => 'Comportamiento al republicar',
    'When the patient already has an IPS published from PAIO. Replace sends relatesTo replaces pointing to the last successful publication, so the platform marks it superseded. Only add sends each IPS as an independent document.' => 'Aplica cuando el paciente ya tiene un IPS publicado desde PAIO. Reemplazar envía relatesTo replaces apuntando a la última publicación exitosa, para que la plataforma la marque como reemplazada (superseded). Solo agregar envía cada IPS como un documento independiente.',
    'Replace the previous IPS' => 'Reemplazar el IPS anterior',
    'Only add a new one' => 'Solo agregar uno nuevo',

    // Result panel, patient history and Inicio (templates/publish/_panel, Publish\RecentPublications).
    'Replaced document (index id)' => 'Documento reemplazado (ID de índice)',
    'replaces index id' => 'reemplaza el ID de índice',
];
