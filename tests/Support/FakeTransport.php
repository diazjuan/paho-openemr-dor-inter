<?php

/**
 * HttpTransport that replays queued results and records every request.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpRequest;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpTransport;

final class FakeTransport implements HttpTransport
{
    /** @var list<HttpResult> */
    private array $queue = [];

    /** @var list<HttpRequest> */
    public array $requests = [];

    public function queue(HttpResult ...$results): self
    {
        foreach ($results as $result) {
            $this->queue[] = $result;
        }
        return $this;
    }

    public function send(HttpRequest $request): HttpResult
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new \LogicException('FakeTransport: no queued response for ' . $request->url);
        }
        return array_shift($this->queue);
    }
}
