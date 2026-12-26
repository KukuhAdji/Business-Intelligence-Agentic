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
        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk memproses reservasi ini.');
    }

    public function reject(User $user, Reservation $reservation): Response
    {
        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk membatalkan reservasi ini.');
    }

    public function escalate(User $user, Reservation $reservation): Response
    {
        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk mengeskalasi reservasi ini.');
    }
}
