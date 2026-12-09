<?php

/**
 * Fixed codes of the IPS document (national guide 0.2.2, IPS 2.0.0-ballot
 * base, Postman IPS example). Anything a hospital may need to change is a
 * setting (IpsOptions); these values are defined by the guide itself.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

final class IpsCodes
{
    public const LOINC = 'http://loinc.org';

    /** Composition.type of the patient summary (DocumentReferenceDONPS pattern). */
    public const DOCUMENT_TYPE_CODE = '60591-5';
    public const DOCUMENT_TYPE_DISPLAY = 'Patient summary Document';

    /** Required IPS sections. Titles are the Spanish titles of the guide examples. */
    public const SECTION_PROBLEMS = 'problems';
    public const SECTION_ALLERGIES = 'allergies';
    public const SECTION_MEDICATIONS = 'medications';

    /** Section key => code, LOINC display and title, in the order of the Postman example. */
    public const SECTIONS = [
        self::SECTION_PROBLEMS => ['code' => '11450-4', 'display' => 'Problem list Reported', 'title' => 'Condiciones del Paciente'],
        self::SECTION_MEDICATIONS => ['code' => '10160-0', 'display' => 'Hx of Medication use', 'title' => 'Medicamentos'],
        self::SECTION_ALLERGIES => ['code' => '48765-2', 'display' => 'Allergies and adverse reactions Document', 'title' => 'Alergias'],
    ];

    /** emptyReason of a required section with no item (IPS base rule ips-comp-1). */
    public const EMPTY_REASON_SYSTEM = 'http://terminology.hl7.org/CodeSystem/list-empty-reason';
    public const EMPTY_REASON_CODE = 'unavailable';
    public const EMPTY_REASON_DISPLAY = 'Unavailable';
    /** Narrative of an empty section, Spanish because it travels inside the document. */
    public const EMPTY_SECTION_TEXT = 'No hay información registrada en la historia clínica.';

    /** CodeSystem of identifier types, patient and practitioner (CodeSystem-CSIdentificadoresPersona). */
    public const ID_TYPE_SYSTEM = 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona';

    /**
     * CodeSystem displays (CodeSystem-CSTipoIdentificacionDO.json). The value
     * sets show "Cédula de Identidad" for CED, but the organizers' validator
     * checks the CodeSystem display "Cédula" (warning otherwise, checked
     * 2026-12-08), so codings carry these.
     */
    public const ID_TYPE_DISPLAY = [
        'CED' => 'Cédula',
        'PAS' => 'Pasaporte',
        'NSS' => 'Número de Seguridad Social',
        'RN' => 'Registro Nacional',
        'MR' => 'Record médico',
        'EX' => 'Exequátur',
    ];

    /** VSTipoIdentifPacDO codes => display. */
    public const PATIENT_ID_TYPES = [
        'CED' => self::ID_TYPE_DISPLAY['CED'],
        'PAS' => self::ID_TYPE_DISPLAY['PAS'],
        'NSS' => self::ID_TYPE_DISPLAY['NSS'],
        'RN' => self::ID_TYPE_DISPLAY['RN'],
        'MR' => self::ID_TYPE_DISPLAY['MR'],
    ];

    /** VSTipoIdentifProfDO codes. */
    public const PRACTITIONER_ID_TYPES = ['CED', 'PAS', 'EX'];

    /** VSEspecialidadDO codes (CodeSystem-CSEspecialidadDO). */
    public const SPECIALTIES = ['MG', 'MI', 'PED', 'GINOBS', 'CARD', 'ENF', 'FARM'];

    public const ORG_TYPE_SYSTEM = 'http://terminology.hl7.org/CodeSystem/organization-type';

    /** HL7 organization-type displays for the codes offered by setting org_type. */
    public const ORG_TYPE_DISPLAY = [
        'prov' => 'Healthcare Provider', 'dept' => 'Hospital Department', 'team' => 'Organizational team',
        'govt' => 'Government', 'ins' => 'Insurance Company', 'pay' => 'Payer', 'edu' => 'Educational Institute',
        'reli' => 'Religious Institution', 'crs' => 'Clinical Research Sponsor', 'cg' => 'Community Group',
        'bus' => 'Non-Healthcare Business or Corporation', 'other' => 'Other',
    ];

    public const CONDITION_CLINICAL_SYSTEM = 'http://terminology.hl7.org/CodeSystem/condition-clinical';
    public const CONDITION_VERIFICATION_SYSTEM = 'http://terminology.hl7.org/CodeSystem/condition-ver-status';
    public const CONDITION_VERIFICATION_CODES = ['unconfirmed', 'provisional', 'differential', 'confirmed', 'refuted', 'entered-in-error'];

    public const ALLERGY_CLINICAL_SYSTEM = 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical';
    public const ALLERGY_VERIFICATION_SYSTEM = 'http://terminology.hl7.org/CodeSystem/allergyintolerance-verification';
    public const ALLERGY_VERIFICATION_CODES = ['unconfirmed', 'confirmed', 'refuted', 'entered-in-error'];

    /** OpenEMR list severity_ccda option => AllergyIntolerance.criticality. Others are left out. */
    public const CRITICALITY = [
        'mild' => 'low', 'mild_to_moderate' => 'low', 'moderate' => 'low',
        'moderate_to_severe' => 'high', 'severe' => 'high', 'life_threatening_severity' => 'high', 'fatal' => 'high',
    ];

    /** OpenEMR code type key (lists.diagnosis prefix) => FHIR system URI. Unknown types are sent as text only. */
    public const CODE_SYSTEMS = [
        'ICD10' => 'http://hl7.org/fhir/sid/icd-10',
        'ICD11' => 'http://id.who.int/icd/release/11/mms',
        'SNOMED-CT' => 'http://snomed.info/sct',
        'SNOMED' => 'http://snomed.info/sct',
        'RXCUI' => 'http://www.nlm.nih.gov/research/umls/rxnorm',
        'RXNORM' => 'http://www.nlm.nih.gov/research/umls/rxnorm',
    ];

    /** Profile names, appended to setting profile_base_url. */
    public const PROFILE_BUNDLE = 'BundleNPSDO';
    public const PROFILE_PATIENT = 'PatientDO';
    public const PROFILE_PRACTITIONER = 'PractitionerDO';
    public const PROFILE_ORGANIZATION = 'OrganizationDO';
    public const PROFILE_CONDITION = 'ConditionDO';
    public const PROFILE_ALLERGY = 'AllergyIntoleranceDO';
    public const PROFILE_MEDICATION = 'MedicationStatementDO';
    public const COMPOSITION_PROFILES = ['CompositionDONPS', 'CompositionDO'];

    /** Resource type => profile name (Composition comes from the setting). */
    public const PROFILE_BY_TYPE = [
        'Bundle' => self::PROFILE_BUNDLE,
        'Patient' => self::PROFILE_PATIENT,
        'Practitioner' => self::PROFILE_PRACTITIONER,
        'Organization' => self::PROFILE_ORGANIZATION,
        'Condition' => self::PROFILE_CONDITION,
        'AllergyIntolerance' => self::PROFILE_ALLERGY,
        'MedicationStatement' => self::PROFILE_MEDICATION,
    ];
}
