<?php

/**
 * Guide codes for PractitionerDO (national guide 0.2.2, package.tgz):
 * identifier type from VSTipoIdentifProfDO (system CSIdentificadoresPersona)
 * and qualification.code from VSEspecialidadDO (system CSEspecialidadDO).
 *
 * DISPLAY maps hold the guide's own Spanish display, sent in FHIR codings.
 * LABEL maps hold English sources for xl(), shown on screen.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Practitioner;

final class PractitionerCodes
{
    /** CodeSystem of the identifier type coding (ValueSet-VSTipoIdentifProfDO.json). */
    public const ID_TYPE_SYSTEM = 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona';

    /** CodeSystem of qualification.code (CodeSystem-CSEspecialidadDO.json). */
    public const SPECIALTY_SYSTEM = 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSEspecialidadDO';

    /** VSTipoIdentifProfDO: code => guide display. */
    public const ID_TYPE_DISPLAY = [
        'CED' => 'Cédula de Identidad',
        'PAS' => 'Pasaporte',
        'EX' => 'Exequátur',
    ];

    /** Identifier type code => English source for the screen. */
    public const ID_TYPE_LABEL = [
        'CED' => 'Cédula (CED)',
        'PAS' => 'Passport (PAS)',
        'EX' => 'Exequatur (EX)',
    ];

    /** Identifier type code => setting that holds its identifier.system (CORE-004), declared by features/02-settings. */
    public const ID_TYPE_SYSTEM_SETTING = [
        'CED' => 'practitioner_system_ced',
        'PAS' => 'practitioner_system_pas',
        'EX' => 'practitioner_system_ex',
    ];

    /** CSEspecialidadDO: code => guide display. */
    public const SPECIALTY_DISPLAY = [
        'MG' => 'Medicina general',
        'MI' => 'Medicina interna',
        'PED' => 'Pediatría',
        'GINOBS' => 'Ginecología y obstetricia',
        'CARD' => 'Cardiología',
        'ENF' => 'Enfermería',
        'FARM' => 'Farmacia',
    ];

    /** Specialty code => English source for the screen; same texts as the options of setting practitioner_default_specialty (features/02-settings). */
    public const SPECIALTY_LABEL = [
        'MG' => 'General medicine (MG)',
        'MI' => 'Internal medicine (MI)',
        'PED' => 'Pediatrics (PED)',
        'GINOBS' => 'Gynecology and obstetrics (GINOBS)',
        'CARD' => 'Cardiology (CARD)',
        'ENF' => 'Nursing (ENF)',
        'FARM' => 'Pharmacy (FARM)',
    ];

    /** Setting that holds the specialty used when a profile has none, declared by features/02-settings. */
    public const DEFAULT_SPECIALTY_SETTING = 'practitioner_default_specialty';
}
