<?php

/**
 * Shared plumbing for the module's public pages: ACL gate, CSRF, Twig with
 * the module namespace, URLs and JSON replies.
 *
 * Pages include public/_bootstrap.php, which creates one Page as $page.
 * Twig runs with autoescape off (OpenEMR's TwigContainer), so templates must
 * use the |text and |attr filters on every value.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Web;

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleServices;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Twig\Environment;

final class Page
{
    /** CSRF subject used by every module form (spec "Security"). */
    public const CSRF_SUBJECT = 'default';

    private SessionInterface $session;
    private ModuleServices $services;
    private ?Environment $twig = null;

    public function __construct(SessionInterface $session, ModuleServices $services)
    {
        $this->session = $session;
        $this->services = $services;
    }

    public function services(): ModuleServices
    {
        return $this->services;
    }

    /**
     * @return int users.id of the logged-in user, 0 when unknown.
     */
    public function userId(): int
    {
        return (int)$this->session->get('authUserID', 0);
    }

    /**
     * @param string $section ACL section, for example "admin".
     * @param string $value   ACL value, for example "super".
     * @return bool True when the current user has it.
     */
    public function allowed(string $section, string $value): bool
    {
        return AclMain::aclCheckCore($section, $value);
    }

    /**
     * Stop with HTTP 403 unless the user has the ACL pair.
     *
     * @param string $section ACL section.
     * @param string $value   ACL value.
     * @param bool   $json    Reply with JSON instead of a page.
     */
    public function requireAcl(string $section, string $value, bool $json = false): void
    {
        if ($this->allowed($section, $value)) {
            return;
        }
        if ($json) {
            self::json(403, ['ok' => false, 'message' => xl('Access Denied')]);
        }
        http_response_code(403);
        $this->render('@' . ModuleInfo::TWIG_NAMESPACE . '/core/message.html.twig', [
            'title' => xl('Access Denied'),
            'message' => xl('You do not have permission to open this page.'),
        ]);
        exit;
    }

    /**
     * @return string CSRF token for hidden form fields and fetch() bodies.
     */
    public function csrfToken(): string
    {
        return CsrfUtils::collectCsrfToken($this->session, self::CSRF_SUBJECT);
    }

    /**
     * Stop with HTTP 403 unless the request is a POST carrying a valid token
     * in csrf_token_form.
     *
     * @param bool $json Reply with JSON instead of plain text.
     */
    public function requirePostCsrf(bool $json = false): void
    {
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        $token = $_POST['csrf_token_form'] ?? '';
        if ($isPost && is_string($token) && CsrfUtils::verifyCsrfToken($token, $this->session, self::CSRF_SUBJECT)) {
            return;
        }
        if ($json) {
            self::json(403, ['ok' => false, 'message' => xl('Authentication Error')]);
        }
        CsrfUtils::csrfNotVerified();
    }

    /**
     * @param string $relative Path under public/, for example "settings/index.php".
     * @return string Absolute web path.
     */
    public function url(string $relative): string
    {
        return ModuleInfo::publicUrl((string)($GLOBALS['webroot'] ?? ''), $relative);
    }

    /**
     * Render a template with the common variables and echo it.
     *
     * Common variables: csrf_token, home_url, assets_url, menu_label, module_url (callable via url()).
     *
     * @param string $template Twig name, "@paio_dor/<feature>/<file>.html.twig".
     * @param array  $vars     Template variables; they override common ones.
     */
    public function render(string $template, array $vars = []): void
    {
        echo $this->twig()->render($template, $vars + $this->commonVars());
    }

    /**
     * Send a JSON reply and stop.
     *
     * @param int   $status HTTP status.
     * @param array $data   Body.
     */
    public static function json(int $status, array $data): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function twig(): Environment
    {
        if ($this->twig === null) {
            $this->twig = (new TwigContainer(null, $GLOBALS['kernel'] ?? null))->getTwig();
            $loader = $this->twig->getLoader();
            if (!method_exists($loader, 'addPath')) {
                throw new \RuntimeException('Twig loader cannot take the module template path');
            }
            $loader->addPath(ModuleInfo::rootDir() . '/templates', ModuleInfo::TWIG_NAMESPACE);
        }
        return $this->twig;
    }

    private function commonVars(): array
    {
        $menuLabel = 'PAIO Interoperabilidad DOR';
        try {
            $menuLabel = (string)$this->services->settings()->get('menu_label');
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Menu label unavailable: ' . $e->getMessage());
        }
        return [
            'csrf_token' => $this->csrfToken(),
            'home_url' => $this->url('index.php'),
            'assets_url' => $this->url('assets'),
            'menu_label' => xl($menuLabel),
        ];
    }
}
