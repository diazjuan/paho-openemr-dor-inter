<?php

/**
 * Fixed codes of the two documents of issue 25, from the national guide
 * 0.2.2 (profiles CompositionDONotif, ConditionCasoEpidemiologicoDO,
 * CompositionDOOnco, PrimaryCancerConditionDO and their DocumentReference
 * and Bundle profiles) and the organizers' Postman examples "ECR A" and
 * "ONCO B". Only what the guide requires is sent.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Reports;

final class ReportCodes
{
    /** Track 3, individual case notification. */
    public const ECR = 'ECR';
    /** Track 2, oncology document for the national cancer registry (RENAC). */
    public const ONCO = 'ONCO';

    /** Profiles, codes and titles per kind. Section systems are national CodeSystems (see codeSystem()). */
    public const KINDS = [
        self::ECR => [
            'bundle' => 'BundleNotifDO', 'composition' => 'CompositionDONotif', 'doc_ref' => 'DocumentReferenceDONotif',
            'condition' => 'ConditionCasoEpidemiologicoDO', 'code' => '68991-9', 'display' => 'Case notification panel',
            'title' => 'Notificación individual de caso', 'section_system' => 'CSSeccionesNotificacionDO',
            'section_code' => 'evento', 'section_display' => null, 'section_title' => 'Datos de la enfermedad',
            'default_verification' => 'provisional', 'onset_required' => false,
        ],
        self::ONCO => [
            'bundle' => 'BundleOncoDO', 'composition' => 'CompositionDOOnco', 'doc_ref' => 'DocumentReferenceDOOnco',
            'condition' => 'PrimaryCancerConditionDO', 'code' => '115562-1', 'display' => 'Oncology Clinical Document',
            'title' => 'Registro Nacional de Cáncer', 'section_system' => 'CSSeccionesOncoDO',
            'section_code' => 'diagnostico', 'section_display' => 'Diagnóstico de cáncer primario', 'section_title' => 'Diagnóstico',
            'default_verification' => 'confirmed', 'onset_required' => true,
        ],
    ];

    /** Category of the case condition (CSCategoriaNotificacionDO, ConditionCasoEpidemiologicoDO slice evento). */
    public const ECR_CATEGORY_SYSTEM = 'CSCategoriaNotificacionDO';
    public const ECR_CATEGORY_CODE = 'evento-epidemiologico';

    /** Category of the primary cancer condition in the guide example. */
    public const ONCO_CATEGORY_SYSTEM = 'http://terminology.hl7.org/CodeSystem/condition-category';
    public const ONCO_CATEGORY_CODE = 'problem-list-item';

    /** CIE-O-3 topography, required bodySite of PrimaryCancerConditionDO (VSCIEO3TopografiaDO). */
    public const ICDO3_SYSTEM = 'http://terminology.hl7.org/CodeSystem/icd-o-3';
    /** Topography codes are C00.0 to C80.9. */
    public const TOPOGRAPHY_PATTERN = '/^C\d{2}\.\d$/';

    public const ICD10_SYSTEM = 'http://hl7.org/fhir/sid/icd-10';

    /** condition-ver-status codes offered on the screen. */
    public const VERIFICATION = ['provisional', 'differential', 'unconfirmed', 'confirmed', 'refuted'];

    /**
     * @param string $kind ECR or ONCO.
     * @return array The KINDS entry.
     * @throws \InvalidArgumentException For any other kind.
     */
    public static function kind(string $kind): array
    {
        if (!isset(self::KINDS[$kind])) {
            throw new \InvalidArgumentException('Unknown report kind');
        }
        return self::KINDS[$kind];
    }

    /**
     * National CodeSystem URL next to the profiles: the guide publishes
     * StructureDefinition and CodeSystem under the same base.
     *
     * @param string $profileBase Setting profile_base_url, ending in /StructureDefinition.
     * @param string $name        CodeSystem name, for example CSSeccionesNotificacionDO.
     * @return string Canonical URL.
     */
    public static function codeSystem(string $profileBase, string $name): string
    {
        $base = preg_replace('#/StructureDefinition$#', '', rtrim($profileBase, '/'));
        return $base . '/CodeSystem/' . $name;
    }

    /**
     * @param string $kind ECR or ONCO.
     * @return array{key: string, profile: string, code: string, display: string} DocumentReference type for
     *         TransactionBuilder::build() and PublishService.
     */
    public static function docType(string $kind): array
    {
        $k = self::kind($kind);
        return ['key' => $kind, 'profile' => $k['doc_ref'], 'code' => $k['code'], 'display' => $k['display']];
    }
}
