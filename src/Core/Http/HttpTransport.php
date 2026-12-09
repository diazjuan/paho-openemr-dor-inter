<?php

/**
 * Sends one HTTP request. DorHttpClient depends on this port so tests can
 * replay recorded platform responses without a network.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

interface HttpTransport
{
    /**
     * @param HttpRequest $request Fully resolved request.
     * @return HttpResult Never throws for network problems; reports them in HttpResult::$failure.
     */
    public function send(HttpRequest $request): HttpResult;
}
