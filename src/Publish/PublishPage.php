<?php

/**
 * Publish part of the "Publicar IPS" screen (spec "Screens", F5 steps 5
 * and 6): the Publicar form key, the result panel of one attempt, the
 * Verificar result and the patient's publication history.
 *
 * The endpoints check patients/med and CSRF before calling these methods.
 * The document published is rebuilt from the chart with IpsPage::vars(), so
 * it is the same document the preview showed, under the same blocking rules.
 * Messages are English sources; the template translates them.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentReferenceParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRegistryService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRetrieveService;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPage;

final class PublishPage
{
    public const ACTION_PUBLISH = 'publish';
    public const ACTION_VERIFY = 'verify';

    public const NOTICES = [
        PublishService::BUSY => 'A publication of this patient is already running. Wait for its result.',
        PublishService::DUPLICATE => 'This form was already sent once; the result of that attempt is shown.',
    ];

    /**
     * Template variables under the key "publish".
     *
     * @param Page       $page          Current page.
     * @param int        $pid           Selected patient, 0 for none.
     * @param int        $publicationId Attempt to show in the result panel, 0 for none.
     * @param string     $notice        NOTICES key or "".
     * @param array|null $verification  verify() result to show.
     * @return array{publish: array}
     */
    public static function vars(Page $page, int $pid, int $publicationId, string $notice = '', ?array $verification = null): array
    {
        $options = PublishOptions::fromSettings($page->services()->settings());
        $repository = new PublicationRepository();
        $result = $publicationId > 0 ? $repository->find($publicationId, $pid) : null;
        return ['publish' => [
            'url' => $page->url('publish/index.php'),
            'page_url' => $page->url('ips/index.php'),
            'submit_key' => bin2hex(random_bytes(16)),
            'notice' => self::NOTICES[$notice] ?? null,
            'result' => $result === null ? null : self::display($result),
            'verification' => $verification,
            'history' => array_map([self::class, 'display'], $repository->history($pid, $options->historyRows)),
            'sender_missing' => $options->sourceValue === '',
            'settings_url' => $page->url('settings/index.php#group-institution'),
        ]];
    }

    /**
     * Rebuild the document from the chart and publish it (POST action=publish).
     *
     * @param Page  $page Current page (ACL and CSRF checked).
     * @param array $post $_POST: pid, author, submit_key.
     * @return string Relative URL to redirect to (303), showing the result.
     * @throws \InvalidArgumentException When pid or submit_key is missing.
     */
    public static function publish(Page $page, array $post): string
    {
        $pid = (int)($post['pid'] ?? 0);
        $authorId = (int)($post['author'] ?? 0);
        $vars = IpsPage::vars($page, $pid, '', $authorId, false, null, null, $post);
        if ($vars['preview'] === null) {
            throw new \InvalidArgumentException('Patient not found');
        }
        $services = $page->services();
        $builder = new TransactionBuilder(PublishOptions::fromSettings($services->settings()));
        $service = new PublishService($services->httpClient(), new PublicationRepository(), $builder);
        $outcome = $service->publish([
            'pid' => $pid,
            'user_id' => $page->userId(),
            'encounter' => self::encounter($pid),
            'document' => $vars['preview']['bundle'],
            'can_publish' => (bool)$vars['preview']['can_publish'],
            'submit_key' => is_string($post['submit_key'] ?? null) ? $post['submit_key'] : '',
            'timestamp' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:sP'),
            'republish_mode' => (string)$services->settings()->get('republish_mode'),
        ]);
        $query = 'pid=' . $pid . '&author=' . (int)$vars['author_id'];
        if ($outcome['id'] > 0) {
            $query .= '&publication=' . $outcome['id'];
        }
        if ($outcome['outcome'] !== PublishService::DONE) {
            $query .= '&pub_notice=' . $outcome['outcome'];
        }
        return 'ips/index.php?' . $query;
    }

    /**
     * Run Verificar for one attempt (POST action=verify) and record the result.
     *
     * @param Page  $page Current page (ACL and CSRF checked).
     * @param array $post $_POST: pid, publication.
     * @return array verify() result plus error (array|null: title, detail, issues) when a call failed.
     */
    public static function verify(Page $page, array $post): array
    {
        $pid = (int)($post['pid'] ?? 0);
        $id = (int)($post['publication'] ?? 0);
        $repository = new PublicationRepository();
        $row = $repository->find($id, $pid);
        if ($row === null) {
            return ['ok' => false, 'message' => 'Publication not found.', 'checks' => [], 'error' => null];
        }
        $vars = IpsPage::vars($page, $pid, '', 0, false, null, null);
        $identifier = $vars['chart']['patient']['identifier'] ?? null;
        $client = $page->services()->httpClient();
        $service = new VerifyService(new DocumentRegistryService($client, new DocumentReferenceParser()), new DocumentRetrieveService($client));
        try {
            $result = $service->verify($row, is_array($identifier) ? $identifier : null) + ['error' => null];
        } catch (DorClientException | DocumentException | \InvalidArgumentException $e) {
            $error = DocumentMessages::describe($e, $page->services()->settings()->catalogue(), date('Y-m-d H:i:s'));
            $result = ['ok' => false, 'message' => VerifyService::CALL_FAILED, 'checks' => [], 'ids' => [], 'error' => $error];
        }
        $repository->recordVerification($id, $result['ok'], $result['message'], $result['ids']);
        AuditService::record('ips_verify', $result['ok'] ? AuditService::OUTCOME_OK : AuditService::OUTCOME_ERROR, $page->userId(), $pid, (string)$id, $result['message']);
        return $result;
    }

    /**
     * @param array $row paio_dor_publication row.
     * @return array Row with display fields: ok, when, issues.
     */
    public static function display(array $row): array
    {
        $row['ok'] = ($row['status'] ?? '') === PublicationRepository::STATUS_OK;
        $row['when'] = (string)($row['attempted_at'] ?? '');
        $row['issues'] = $row['outcome_issues'] ?? [];
        return $row;
    }

    /** @return int|null Encounter open in this session when it belongs to the chart. */
    private static function encounter(int $pid): ?int
    {
        $encounter = (int)($_SESSION['encounter'] ?? 0);
        if ($encounter <= 0) {
            return null;
        }
        $row = sqlQuery('SELECT encounter FROM form_encounter WHERE encounter = ? AND pid = ?', [$encounter, $pid]);
        return is_array($row) && isset($row['encounter']) ? $encounter : null;
    }
}
