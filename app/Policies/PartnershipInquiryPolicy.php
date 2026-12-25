<?php

namespace App\Policies;

use App\Models\PartnershipInquiry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PartnershipInquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isManager();
    }

    public function sendClarification(User $user, PartnershipInquiry $inquiry): Response
    {
        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk mengirim balasan klarifikasi.');
    }

    public function decideFinal(User $user, PartnershipInquiry $inquiry): Response
    {
        return $user->isOwner()
            ? Response::allow()
            : Response::deny('Keputusan final kerja sama dan penguncian jadwal ruang hanya dapat dilakukan oleh Pemilik.');
    }
}
