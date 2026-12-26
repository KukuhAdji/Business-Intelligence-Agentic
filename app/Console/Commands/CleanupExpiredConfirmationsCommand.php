<?php

namespace App\Console\Commands;

use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use Illuminate\Console\Command;

class CleanupExpiredConfirmationsCommand extends Command
{
    protected $signature = 'brise:cleanup-expired-confirmations';

    protected $description = 'Hapus otomatis booking yang belum dikonfirmasi email dalam 10 menit dan akhiri kerja sama melewati 2x24 jam.';

    public function handle(
        ReservationBookingService $bookingService,
        PartnershipTriageService $partnershipService,
    ): int {
        $deletedBookings = $bookingService->purgeExpiredUnconfirmedBookings();
        $expiredPartnerships = $partnershipService->expireOverduePartnerships();

        $this->info("AI Agentic cleanup selesai: {$deletedBookings} booking kedaluwarsa dihapus, {$expiredPartnerships} pengajuan kerja sama kedaluwarsa.");

        return self::SUCCESS;
    }
}
