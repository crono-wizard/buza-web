<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Permanently redirects www.<site domain> to the bare site domain,
 * keeping scheme, non-default port, path and query string.
 */
class RedirectWwwController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        $target = $request->getScheme().'://'.config('buza.domains.site').$port.$request->getRequestUri();

        return redirect()->away($target, 301);
    }
}
