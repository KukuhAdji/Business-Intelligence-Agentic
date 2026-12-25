<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isManager();
    }

    public function approve(User $user, Reservation $reservation): Response
    {
        if ($reservation->tier >= 3) {
            return $user->isOwner()
                ? Response::allow()
                : Response::deny('Reservasi Tingkat 3 hanya dapat diputuskan oleh Pemilik.');
        }

        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk memproses reservasi ini.');
    }

    public function reject(User $user, Reservation $reservation): Response
    {
        return $this->approve($user, $reservation);
    }

    public function escalate(User $user, Reservation $reservation): Response
    {
        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk mengeskalasi reservasi ini.');
    }
}
