<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt per domain. There is no static public/robots.txt: Apache would
 * serve it on both domains before Laravel.
 */
class RobotsController extends Controller
{
    private const DISALLOW_ALL = "User-agent: *\nDisallow: /\n";

    private const ALLOW_ALL = "User-agent: *\nDisallow:\n";

    /** Public site: open in production only (staging must not be indexed). */
    public function site(): Response
    {
        return $this->text(app()->isProduction() ? self::ALLOW_ALL : self::DISALLOW_ALL);
    }

    /** Management domain: never indexed. */
    public function gestion(): Response
    {
        return $this->text(self::DISALLOW_ALL);
    }

    private function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
