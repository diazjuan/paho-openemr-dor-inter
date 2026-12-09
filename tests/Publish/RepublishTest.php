<?php

/**
 * Republish behaviour (issue 13, D7) with a stubbed transport and stubbed DB
 * functions: relatesTo replaces is sent only with the setting on replace and
 * a previous successful publication; the target is the index_id of the last
 * ok row, never of an error row; "add" never sends relatesTo; the row keeps
 * replaced_index_id and the history and Inicio show it. Test data only.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Publish/RepublishTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish {

    /** In-memory paio_dor_publication rows by id. */
    $GLOBALS['__rep'] = ['rows' => []];

    function sqlInsert($sql, $params = [])
    {
        $row = array_combine(PublicationRepository::FIELDS, $params);
        $row['id'] = count($GLOBALS['__rep']['rows']) + 1;
        $row['attempted_at'] = '2026-12-08 10:00:' . sprintf('%02d', $row['id']);
        $GLOBALS['__rep']['rows'][$row['id']] = $row;
        return $row['id'];
    }

    function sqlQuery($sql, $params = [])
    {
        if (str_contains($sql, 'GET_LOCK')) {
            return ['got' => 1];
        }
        if (str_contains($sql, 'RELEASE_LOCK')) {
            return ['released' => 1];
        }
        if (str_contains($sql, 'submit_key = ?')) {
            return false;
        }
        if (str_contains($sql, 'status = ? AND index_id IS NOT NULL')) {
            $ok = array_filter(
                $GLOBALS['__rep']['rows'],
                static fn($r) => (int)$r['pid'] === (int)$params[0] && $r['status'] === $params[1] && $r['index_id'] !== null
            );
            return $ok === [] ? false : end($ok);
        }
        throw new \LogicException('Unexpected query ' . $sql);
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit {

    function sqlInsert($sql, $params = [])
    {
        return 1;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
    use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublicationRepository;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishOptions;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\RecentPublications;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\RepublishPolicy;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\TransactionBuilder;

    require_once __DIR__ . '/../bootstrap.php';

    /** Platform answer recorded in issue 11 with its index id swapped, so each success has its own id. */
    function okAnswer(string $indexId): HttpResult
    {
        $body = str_replace('DocumentReference/1678/', 'DocumentReference/' . $indexId . '/', fixture('publish-iti65-200-transaction-response.json'));
        return HttpResult::response(200, $body);
    }

    /**
     * Publish once for pid 101 and return the DocumentReference sent and the stored row.
     *
     * @return array{docref: array|null, row: array}
     */
    function publishOnce(string $mode, HttpResult $answer): array
    {
        $transport = (new FakeTransport())->queue(
            HttpResult::response(200, (string)json_encode(['access_token' => 'test-token', 'token_type' => 'Bearer', 'expires_in' => 900])),
            $answer
        );
        $settings = new ConnectionSettings(
            'https://dr.example.test',
            ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
            'client-test',
            'secret-test-value',
            false,
            10,
            30
        );
        $client = new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
        $options = new PublishOptions('https://digital.msp.gob.do/fhir/conectaton/StructureDefinition', 'https://digital.msp.gob.do/fhir/sid/institucion-emisora', 'SENDER-TEST', 'https://digital.msp.gob.do/identifiers/organization', 'ORG-TEST-001', 'Hospital de prueba', true, 20);
        $service = new PublishService($client, new PublicationRepository(), new TransactionBuilder($options));
        $ipsOptions = IpsFixtures::options();
        $chart = IpsFixtures::chart($ipsOptions, null, ['salbutamol inhalado' => 'R03AC02']);
        $document = (new IpsBuilder($ipsOptions, IpsFixtures::uuids()))->build($chart, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
        $service->publish([
            'pid' => 101, 'user_id' => 5, 'encounter' => null, 'document' => $document, 'can_publish' => true,
            'submit_key' => bin2hex(random_bytes(16)), 'timestamp' => IpsFixtures::TIMESTAMP, 'republish_mode' => $mode,
        ]);
        $post = $transport->requests[1] ?? null;
        $sent = $post === null ? null : json_decode((string)$post->body, true);
        return ['docref' => $sent['entry'][1]['resource'] ?? null, 'row' => end($GLOBALS['__rep']['rows'])];
    }

    // First publication with replace on: nothing to replace yet.
    $first = publishOnce(RepublishPolicy::MODE_REPLACE, okAnswer('1678'));
    check(!isset($first['docref']['relatesTo']), 'replace on, no previous publication: no relatesTo');
    check($first['row']['replaced_index_id'] === null && $first['row']['index_id'] === '1678', 'first row has no replaced id');

    // A later attempt fails: it must not become the replace target.
    $failed = publishOnce(RepublishPolicy::MODE_REPLACE, HttpResult::response(400, fixture('publish-iti65-400-operation-outcome.json')));
    check($failed['row']['status'] === 'error' && $failed['row']['index_id'] === null, 'error row stored without index id');
    check($failed['docref']['relatesTo'] === [['code' => 'replaces', 'target' => ['reference' => 'DocumentReference/1678']]], 'error attempt also replaced the last ok row');

    // Replace after an error row: target is the last ok row, one relatesTo.
    $second = publishOnce(RepublishPolicy::MODE_REPLACE, okAnswer('1690'));
    check(count($second['docref']['relatesTo']) === 1, 'exactly one relatesTo');
    check($second['docref']['relatesTo'][0] === ['code' => 'replaces', 'target' => ['reference' => 'DocumentReference/1678']], 'target is the index id of the last ok row, not the error row');
    check($second['row']['replaced_index_id'] === '1678', 'replaced_index_id stored');

    // Next replace points at the newest ok row.
    $third = publishOnce(RepublishPolicy::MODE_REPLACE, okAnswer('1700'));
    check($third['docref']['relatesTo'][0]['target']['reference'] === 'DocumentReference/1690', 'target taken from the newest ok row');

    // Only add new: no relatesTo even with earlier publications.
    $added = publishOnce(RepublishPolicy::MODE_ADD, okAnswer('1710'));
    check(!isset($added['docref']['relatesTo']) && $added['row']['replaced_index_id'] === null, 'add mode: no relatesTo, no replaced id');

    // Policy guards.
    checkThrows(static fn() => RepublishPolicy::replaceTarget('other', new PublicationRepository(), 101), \InvalidArgumentException::class, 'unknown mode refused');
    checkThrows(static fn() => RepublishPolicy::replaceTarget(RepublishPolicy::MODE_REPLACE, new PublicationRepository(), 0), \InvalidArgumentException::class, 'pid 0 refused');

    // Inicio shows the replaced document.
    $home = RecentPublications::row($second['row'] + ['fname' => 'Prueba', 'lname' => 'Paciente']);
    check($home['document'] === 'IPS · 1690 (replaces index id 1678)', 'Inicio row names the replaced index id');
    $plain = RecentPublications::row($first['row'] + ['fname' => 'Prueba', 'lname' => 'Paciente']);
    check($plain['document'] === 'IPS · 1678', 'Inicio row without replace unchanged');

    // Setting declared with the issue wording, default replace.
    $declared = require __DIR__ . '/../../features/13-republish/settings.php';
    $setting = $declared['settings'][0];
    check($setting['key'] === 'republish_mode' && $setting['default'] === 'replace', 'setting republish_mode, default replace');
    check(array_keys($setting['options']) === ['replace', 'add'], 'options replace and add');
    $es = require __DIR__ . '/../../features/13-republish/translations.es.php';
    check($es[$setting['options']['replace']] === 'Reemplazar el IPS anterior' && $es[$setting['options']['add']] === 'Solo agregar uno nuevo', 'Spanish option labels');
}
