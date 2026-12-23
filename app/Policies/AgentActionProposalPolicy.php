<?php

namespace App\Policies;

use App\Models\AgentActionProposal;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AgentActionProposalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isStoreManager();
    }

    public function view(User $user, AgentActionProposal $proposal): bool
    {
        return $user->isOwner() || $user->isStoreManager();
    }

    /**
     * Hard-gate Tingkat 3: hanya Owner yang boleh menyetujui, mengubah, atau menolak
     * proposal Tingkat 3 (termasuk PO, keputusan final kemitraan, atau eskalasi Reliability Gate).
     */
    public function decide(User $user, AgentActionProposal $proposal): Response
    {
        $requiresOwner = $proposal->tier >= 3
            || $proposal->is_escalated_by_gate
            || in_array($proposal->proposal_type, ['po', 'partnership_decision'], true);

        if ($requiresOwner) {
            return $user->isOwner()
                ? Response::allow()
                : Response::deny('Aksi Tingkat 3 (PO / Keputusan Final Kemitraan / Eskalasi Reliability Gate) hanya dapat diputuskan oleh Owner.');
        }

        return ($user->isOwner() || $user->isStoreManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk memproses proposal ini.');
    }

    public function approve(User $user, AgentActionProposal $proposal): Response
    {
        return $this->decide($user, $proposal);
    }

    public function edit(User $user, AgentActionProposal $proposal): Response
    {
        return $this->decide($user, $proposal);
    }

    public function reject(User $user, AgentActionProposal $proposal): Response
    {
        return $this->decide($user, $proposal);
    }
}
