<?php

namespace App\Services\Printing;

use App\Data\CashReport;
use App\Data\TicketDocument;
use App\Enums\PrintType;
use App\Models\CashSession;
use App\Models\Sale;

/**
 * The TicketDocument of a print type for a sale or a cash session.
 */
class SaleDocuments
{
    public function __construct(
        private readonly TicketDocumentBuilder $tickets,
        private readonly CashReportDocumentBuilder $reports,
    ) {}

    public function for(Sale|CashSession $subject, PrintType $type): TicketDocument
    {
        if ($subject instanceof CashSession) {
            return $this->reports->build(CashReport::for($subject));
        }

        return match ($type) {
            PrintType::Customer => $this->tickets->customer($subject),
            PrintType::CashCopy => $this->tickets->cashCopy($subject),
            default => $this->tickets->customer($subject, reprint: true),
        };
    }
}
