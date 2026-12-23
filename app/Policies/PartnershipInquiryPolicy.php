<?php

namespace App\Policies;

use App\Models\PartnershipInquiry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PartnershipInquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isStoreManager();
    }

    public function sendClarification(User $user, PartnershipInquiry $inquiry): Response
    {
        return ($user->isOwner() || $user->isStoreManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk mengirim balasan klarifikasi.');
    }

    /**
     * Hard-gate Tingkat 3: hanya Owner yang boleh mengambil keputusan final & mengunci ruang kemitraan.
     */
    public function decideFinal(User $user, PartnershipInquiry $inquiry): Response
    {
        return $user->isOwner()
            ? Response::allow()
            : Response::deny('Keputusan final kemitraan & penguncian jadwal ruang (Tingkat 3) hanya dapat dilakukan oleh Owner.');
    }
}
