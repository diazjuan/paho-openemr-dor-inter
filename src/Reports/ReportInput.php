<?php

/**
 * Reads and checks the form of the "Notificar caso o cáncer" screen. Only
 * the elements the guide requires are asked: the ICD-10 code of the case,
 * its verification status, the recorded date, the onset date (required for
 * the cancer document) and, for cancer, the CIE-O-3 topography.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Reports;

final class ReportInput
{
    /** WHO ICD-10 code as the guide sends it: letter, two digits, optional decimal (A90, C50.4). */
    private const ICD10_PATTERN = '/^[A-Z]\d{2}(\.\d)?$/';
    private const MAX_TEXT = 200;

    /**
     * @param array  $request $_GET or $_POST: kind, code, title, verification, recorded, onset,
     *                        topography_code, topography_display.
     * @param string $today   Y-m-d, default of the recorded date.
     * @return array{kind: string, code: string, title: string, verification: string, recorded: string,
     *               onset: string, topography_code: string, topography_display: string, errors: list<string>}
     *         errors holds English messages for xl(); empty when the case can be sent.
     */
    public static function fromRequest(array $request, string $today): array
    {
        $kind = self::text($request, 'kind') === ReportCodes::ONCO ? ReportCodes::ONCO : ReportCodes::ECR;
        $k = ReportCodes::kind($kind);
        $verification = self::text($request, 'verification');
        $case = [
            'kind' => $kind,
            'code' => self::icd10(self::text($request, 'code')),
            'title' => self::text($request, 'title'),
            'verification' => in_array($verification, ReportCodes::VERIFICATION, true) ? $verification : $k['default_verification'],
            'recorded' => self::date(self::text($request, 'recorded')) ?? $today,
            'onset' => self::date(self::text($request, 'onset')) ?? '',
            'topography_code' => strtoupper(self::text($request, 'topography_code')),
            'topography_display' => self::text($request, 'topography_display'),
        ];
        $case['errors'] = self::errors($case, $k);
        return $case;
    }

    /**
     * The guide binds WHO ICD-10 (one decimal, as C50.4 in its cancer
     * example). OpenEMR loads ICD-10-CM, which stores "A90." for a code with no
     * decimals and adds characters after the WHO subcategory ("C50.412"). The
     * document carries the WHO code: no trailing dot, one decimal at most.
     *
     * @param string $code Code as stored or typed.
     * @return string Upper case WHO ICD-10 code.
     */
    public static function icd10(string $code): string
    {
        $code = rtrim(strtoupper(trim($code)), '.');
        return preg_match('/^([A-Z]\d{2}\.\d)\d+$/', $code, $m) === 1 ? $m[1] : $code;
    }

    private static function errors(array $case, array $k): array
    {
        $errors = [];
        if (preg_match(self::ICD10_PATTERN, $case['code']) !== 1) {
            $errors[] = 'Choose a diagnosis with an ICD-10 code.';
        }
        if ($case['title'] === '') {
            $errors[] = 'The diagnosis needs a name.';
        }
        if ($k['onset_required'] && $case['onset'] === '') {
            $errors[] = 'Enter the date of diagnosis (onset).';
        }
        if ($case['onset'] !== '' && $case['onset'] > $case['recorded']) {
            $errors[] = 'The onset date cannot be after the recorded date.';
        }
        if ($case['kind'] === ReportCodes::ONCO && preg_match(ReportCodes::TOPOGRAPHY_PATTERN, $case['topography_code']) !== 1) {
            $errors[] = 'Enter the CIE-O-3 topography code, such as C50.4.';
        }
        if ($case['kind'] === ReportCodes::ONCO && !str_starts_with($case['code'], 'C') && !str_starts_with($case['code'], 'D0')) {
            $errors[] = 'The cancer document needs a malignant neoplasm code (ICD-10 C00 to C97 or D00 to D09).';
        }
        return $errors;
    }

    private static function text(array $request, string $key): string
    {
        $value = $request[$key] ?? '';
        return is_string($value) ? mb_substr(trim($value), 0, self::MAX_TEXT) : '';
    }

    private static function date(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return ($date !== false && $date->format('Y-m-d') === $value) ? $value : null;
    }
}
