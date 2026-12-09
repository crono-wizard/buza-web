<?php

namespace App\Services\Printing;

use App\Actions\Printing\RecordPrint;
use App\Enums\PrintDriver;
use App\Enums\PrintJobType;
use App\Enums\PrintType;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A print request from a device (TIC-02..05, TIC-07): records each document
 * in print_logs (TIC-04) and answers what the driver needs. The browser gets
 * one HTML URL per document (one dialog each); RawBT gets every document's
 * ESC/POS bytes in one base64 payload (cliente, corte, caja), each followed by
 * the device's paper feed.
 *
 * Recorded when requested: the browser does not say if the dialog was cancelled.
 * Deferred documents (the copia de caja after the pause, P-48) go in "copy"
 * and are not recorded here: the POS records them when it prints or skips them.
 */
class PrintJob
{
    public function __construct(
        private readonly RecordPrint $recordPrint,
        private readonly SaleDocuments $documents,
        private readonly EscPosTicketRenderer $escPos,
    ) {}

    /**
     * @param  Closure(PrintType): string  $htmlUrl  URL of the HTML page of one document
     * @return array{driver: string, urls?: list<string>, escpos?: string, copy?: array{driver: string, urls?: list<string>, escpos?: string}}
     */
    public function handle(
        User $user,
        Sale|CashSession $subject,
        PrintJobType $job,
        PrintDriver $driver,
        Closure $htmlUrl,
        int $feed = EscPosTicketRenderer::DEFAULT_FEED,
    ): array {
        $types = $job->types();

        DB::transaction(function () use ($user, $subject, $types, $driver) {
            foreach ($types as $type) {
                $this->recordPrint->handle($user, $subject, $type, $driver);
            }
        });

        $response = $this->payload($subject, $types, $driver, $htmlUrl, $feed);

        if ($job->deferredTypes() !== []) {
            $response['copy'] = $this->payload($subject, $job->deferredTypes(), $driver, $htmlUrl, $feed);
        }

        return $response;
    }

    /**
     * P-48: the copia de caja of a customer job, asked again after a reload. Not recorded.
     *
     * @param  Closure(PrintType): string  $htmlUrl
     * @return array{driver: string, urls?: list<string>, escpos?: string}
     */
    public function deferredPayload(Sale $sale, PrintDriver $driver, Closure $htmlUrl, int $feed = EscPosTicketRenderer::DEFAULT_FEED): array
    {
        return $this->payload($sale, PrintJobType::Customer->deferredTypes(), $driver, $htmlUrl, $feed);
    }

    /**
     * @param  list<PrintType>  $types
     * @return array{driver: string, urls?: list<string>, escpos?: string}
     */
    private function payload(Sale|CashSession $subject, array $types, PrintDriver $driver, Closure $htmlUrl, int $feed): array
    {
        if ($driver === PrintDriver::RawBt) {
            return [
                'driver' => $driver->value,
                'escpos' => $this->escPos->base64(array_map(fn (PrintType $type) => $this->documents->for($subject, $type), $types), $feed),
            ];
        }

        return ['driver' => $driver->value, 'urls' => array_map($htmlUrl, $types)];
    }
}
