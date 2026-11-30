<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Health check (/up) equivalent to Laravel's default one, registered only
 * on the management domain. Used by scripts/deploy.sh after each deploy.
 */
class HealthController extends Controller
{
    public function __invoke(): Response
    {
        try {
            Event::dispatch(new DiagnosingHealth);
        } catch (Throwable $e) {
            report($e);

            return response('ERROR', 500)->header('Content-Type', 'text/plain');
        }

        return response('OK', 200)->header('Content-Type', 'text/plain');
    }
}
