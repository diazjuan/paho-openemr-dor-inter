<?php

/**
 * Fixed codes of the optional IPS sections. Sources: IPS 2.0.0-ballot
 * Composition-uv-ips (section slices and LOINC codes), Immunization-uv-ips,
 * Observation-results-laboratory-pathology-uv-ips, and the FHIR R4 core
 * vital signs profiles (LOINC codes and UCUM units fixed by each profile).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

final class OptionalCodes
{
    /** Section key => LOINC code, display and Spanish title (the title travels inside the document). */
    public const SECTIONS = [
        OptionalSections::IMMUNIZATIONS => ['code' => '11369-6', 'display' => 'History of Immunization note', 'title' => 'Inmunizaciones'],
        OptionalSections::RESULTS => ['code' => '30954-2', 'display' => 'Relevant diagnostic tests/laboratory data note', 'title' => 'Resultados'],
        OptionalSections::VITAL_SIGNS => ['code' => '8716-3', 'display' => 'Vital signs note', 'title' => 'Signos vitales'],
    ];

    public const PROFILE_IMMUNIZATION = 'Immunization-uv-ips';
    public const PROFILE_RESULT = 'Observation-results-laboratory-pathology-uv-ips';

    /** Vital signs profiles are FHIR R4 core profiles, not IPS ones. */
    public const CORE_PROFILE_BASE = 'http://hl7.org/fhir/StructureDefinition';

    public const CVX = 'http://hl7.org/fhir/sid/cvx';
    public const UCUM = 'http://unitsofmeasure.org';
    public const OBSERVATION_CATEGORY = 'http://terminology.hl7.org/CodeSystem/observation-category';
    public const INTERPRETATION = 'http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation';

    /** OpenEMR procedure_result.result_status (list proc_res_status) => Observation.status. Others are not sent. */
    public const RESULT_STATUS = ['' => 'final', 'final' => 'final', 'prelim' => 'preliminary', 'correct' => 'corrected'];

    /** OpenEMR procedure_result.abnormal (list proc_res_abnormal) => v3 ObservationInterpretation code. */
    public const INTERPRETATION_CODES = ['no' => 'N', 'yes' => 'A', 'high' => 'H', 'low' => 'L', 'vhigh' => 'HH', 'vlow' => 'LL'];

    /** OpenEMR immunizations.completion_status values sent as status completed; refused and not administered are not sent. */
    public const IMMUNIZATION_DONE = ['', 'completed', 'partially_administered'];

    /**
     * Vital sign key => LOINC code and display, R4 core profile name, UCUM code,
     * unit text and Spanish label for the narrative. The key is the source
     * column of form_vitals (bp is bps and bpd).
     */
    public const VITALS = [
        'bp' => ['loinc' => '85354-9', 'display' => 'Blood pressure panel with all children optional', 'profile' => 'bp', 'ucum' => 'mm[Hg]', 'unit' => 'mmHg', 'label' => 'Presión arterial'],
        'pulse' => ['loinc' => '8867-4', 'display' => 'Heart rate', 'profile' => 'heartrate', 'ucum' => '/min', 'unit' => '/min', 'label' => 'Frecuencia cardiaca'],
        'respiration' => ['loinc' => '9279-1', 'display' => 'Respiratory rate', 'profile' => 'resprate', 'ucum' => '/min', 'unit' => '/min', 'label' => 'Frecuencia respiratoria'],
        'temperature' => ['loinc' => '8310-5', 'display' => 'Body temperature', 'profile' => 'bodytemp', 'ucum' => 'Cel', 'unit' => '°C', 'label' => 'Temperatura'],
        'oxygen_saturation' => ['loinc' => '2708-6', 'display' => 'Oxygen saturation in Arterial blood', 'profile' => 'oxygensat', 'ucum' => '%', 'unit' => '%', 'label' => 'Saturación de oxígeno'],
        'weight' => ['loinc' => '29463-7', 'display' => 'Body weight', 'profile' => 'bodyweight', 'ucum' => 'kg', 'unit' => 'kg', 'label' => 'Peso'],
        'height' => ['loinc' => '8302-2', 'display' => 'Body height', 'profile' => 'bodyheight', 'ucum' => 'cm', 'unit' => 'cm', 'label' => 'Talla'],
        'bmi' => ['loinc' => '39156-5', 'display' => 'Body mass index (BMI) [Ratio]', 'profile' => 'bmi', 'ucum' => 'kg/m2', 'unit' => 'kg/m2', 'label' => 'Índice de masa corporal'],
        'head_circ' => ['loinc' => '9843-4', 'display' => 'Head Occipital-frontal circumference', 'profile' => 'headcircum', 'ucum' => 'cm', 'unit' => 'cm', 'label' => 'Perímetro cefálico'],
    ];

    /** Blood pressure components of the R4 bp profile. */
    public const BP_SYSTOLIC = ['loinc' => '8480-6', 'display' => 'Systolic blood pressure'];
    public const BP_DIASTOLIC = ['loinc' => '8462-4', 'display' => 'Diastolic blood pressure'];
}
