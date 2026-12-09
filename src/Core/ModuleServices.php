<?php

/**
 * Builds the shared module services for one request.
 *
 * One instance per request, created by the page bootstrap or by Bootstrap
 * for events. Objects are built on first use and reused within the instance,
 * so settings are read from the database once per request.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionTester;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\CurlTransport;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\SessionTokenStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\CryptoGenCipher;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\GlobalsSettingsStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class ModuleServices
{
    private ?FeatureRegistry $registry = null;
    private ?SettingsService $settings = null;
    private ?DorHttpClient $client = null;
    private ?SessionInterface $session;

    /**
     * @param SessionInterface|null $session Active OpenEMR session; null keeps the token in memory only.
     */
    public function __construct(?SessionInterface $session = null)
    {
        $this->session = $session;
    }

    /**
     * @return FeatureRegistry Registry over the module's features/ folder.
     */
    public function registry(): FeatureRegistry
    {
        return $this->registry ??= new FeatureRegistry(ModuleInfo::rootDir() . '/features');
    }

    /**
     * @return SettingsService Settings from every feature, stored in globals.
     * @throws \LogicException When a feature declares an invalid setting.
     */
    public function settings(): SettingsService
    {
        if ($this->settings === null) {
            $catalogue = SettingsCatalogue::fromFeatureArrays($this->registry()->loadArrays(FeatureRegistry::FILE_SETTINGS));
            $this->settings = new SettingsService($catalogue, new GlobalsSettingsStore(), new CryptoGenCipher());
        }
        return $this->settings;
    }

    /**
     * @return DorHttpClient The platform client, configured from the current settings.
     */
    public function httpClient(): DorHttpClient
    {
        if ($this->client === null) {
            $tokens = $this->session !== null ? new SessionTokenStore($this->session) : new MemoryTokenStore();
            $this->client = new DorHttpClient($this->settings()->connection(), new CurlTransport(), $tokens);
        }
        return $this->client;
    }

    /**
     * @return ConnectionTester "Probar conexión" and the home badge check.
     */
    public function connectionTester(): ConnectionTester
    {
        return new ConnectionTester($this->httpClient());
    }
}
