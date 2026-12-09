<?php

/**
 * Feature 06-profesionales Spanish translations (D20). Key: English source
 * passed to xl()/xlt(), byte for byte. Value: Spanish text.
 *
 * Code labels carry the guide code (MG, CED...) so the screen shows the code
 * a user sees in the platform documentation.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Link from the Practitioner group of Configuración.
    'Open Practitioners' => 'Abrir Profesionales',

    // Guide codes (VSTipoIdentifProfDO, CSEspecialidadDO). Same sources and Spanish as
    // features/02-settings, repeated so this feature does not depend on that file.
    'Cédula (CED)' => 'Cédula (CED)',
    'Passport (PAS)' => 'Pasaporte (PAS)',
    'Exequatur (EX)' => 'Exequátur (EX)',
    'General medicine (MG)' => 'Medicina general (MG)',
    'Internal medicine (MI)' => 'Medicina interna (MI)',
    'Pediatrics (PED)' => 'Pediatría (PED)',
    'Gynecology and obstetrics (GINOBS)' => 'Ginecología y obstetricia (GINOBS)',
    'Cardiology (CARD)' => 'Cardiología (CARD)',
    'Nursing (ENF)' => 'Enfermería (ENF)',
    'Pharmacy (FARM)' => 'Farmacia (FARM)',
    'Default specialty' => 'Especialidad por defecto',

    // Profesionales screen.
    'Practitioners' => 'Profesionales',
    'Identifier, specialty and second surname sent for each practitioner who authors a published document. Only authorized active users are listed.' => 'Identificador, especialidad y segundo apellido que se envían por cada profesional que firma un documento publicado. Solo se listan los usuarios activos autorizados.',
    'Without a specialty, the default specialty is used' => 'Sin especialidad se usa la especialidad por defecto',
    'Change the identifier systems and the default specialty in Configuration' => 'Los sistemas de identificador y la especialidad por defecto se cambian en Configuración',
    'Profile saved.' => 'Perfil guardado.',
    'Users without an identifier' => 'Usuarios sin identificador',
    'Their documents cannot be published until the identifier is filled in.' => 'Sus documentos no se pueden publicar hasta completar el identificador.',
    'Identifier type' => 'Tipo de identificador',
    'Identifier number' => 'Número de identificador',
    'Second surname' => 'Segundo apellido',
    'No identifier' => 'Sin identificador',
    'User' => 'Usuario',
    'Name' => 'Nombre',
    'Specialty' => 'Especialidad',
    'Complete' => 'Completo',
    'Not set' => 'Sin definir',
    'No authorized active users.' => 'No hay usuarios activos autorizados.',

    // Validation and save errors.
    'Choose the identifier type.' => 'Elija el tipo de identificador.',
    'Enter the identifier number for the chosen type.' => 'Ingrese el número del identificador para el tipo elegido.',
    'A cédula has 11 digits.' => 'La cédula tiene 11 dígitos.',
    'Use only letters, digits, dot, dash or slash (at most 64).' => 'Use solo letras, dígitos, punto, guion o barra (máximo 64).',
    'Use only letters, spaces, apostrophe, dot or dash (at most 60).' => 'Use solo letras, espacios, apóstrofo, punto o guion (máximo 60).',
    'This user cannot author documents.' => 'Este usuario no puede firmar documentos.',
    'The row could not be identified. Reload the page.' => 'No se pudo identificar la fila. Recargue la página.',
    'The profile could not be saved. Try again or check the server log.' => 'No se pudo guardar el perfil. Intente de nuevo o revise el registro del servidor.',
];
