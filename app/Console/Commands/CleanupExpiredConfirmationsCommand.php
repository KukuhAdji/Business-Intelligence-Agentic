<?php

namespace App\Console\Commands;

use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use App\Services\SupplyChainService;
use Illuminate\Console\Command;

class CleanupExpiredConfirmationsCommand extends Command
{
    protected $signature = 'brise:cleanup-expired-confirmations';

    protected $description = 'Hapus otomatis booking unconfirmed (>10 menit), akhiri kerja sama (>2x24 jam), dan tandai PO supplier kedaluwarsa (>1x24 jam).';

    public function handle(
        ReservationBookingService $bookingService,
        PartnershipTriageService $partnershipService,
        SupplyChainService $supplyChainService,
    ): int {
        $deletedBookings = $bookingService->purgeExpiredUnconfirmedBookings();
        $expiredPartnerships = $partnershipService->expireOverduePartnerships();
        $expiredSupplierPos = $supplyChainService->expireOverdueSupplierOrders();

        $this->info("AI Agentic cleanup selesai: {$deletedBookings} booking dihapus, {$expiredPartnerships} kerja sama kedaluwarsa, {$expiredSupplierPos} PO supplier kedaluwarsa.");

        return self::SUCCESS;
    }
}
