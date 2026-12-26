<?php

namespace App\Http\Controllers;

use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use Illuminate\View\View;

class PublicConfirmationController extends Controller
{
    public function __construct(
        private readonly ReservationBookingService $bookingService,
        private readonly PartnershipTriageService $partnershipService,
    ) {}

    public function confirmBooking(string $token): View
    {
        $result = $this->bookingService->confirmByEmailToken($token);

        return view('public.booking-confirmation', [
            'state' => $result['state'],
            'reservation' => $result['reservation'],
        ]);
    }

    public function confirmPartnership(string $token): View
    {
        $result = $this->partnershipService->confirmByEmailToken($token);

        return view('public.partnership-confirmation', [
            'state' => $result['state'],
            'inquiry' => $result['inquiry'],
            'reservation' => $result['reservation'],
        ]);
    }
}
