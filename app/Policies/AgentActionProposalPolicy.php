<?php

namespace App\Policies;

use App\Models\AgentActionProposal;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AgentActionProposalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isManager();
    }

    public function view(User $user, AgentActionProposal $proposal): bool
    {
        return $user->isOwner() || $user->isManager();
    }

    public function decide(User $user, AgentActionProposal $proposal): Response
    {
        $requiresOwner = $proposal->tier >= 3
            || $proposal->is_escalated_by_gate
            || in_array($proposal->proposal_type, ['po', 'partnership_decision'], true);

        if ($requiresOwner) {
            return $user->isOwner()
                ? Response::allow()
                : Response::deny('Aksi Tingkat 3 (PO, Keputusan Final Kerja Sama, atau Eskalasi Reliability Gate) hanya dapat diputuskan oleh Pemilik.');
        }

        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin untuk memproses usulan ini.');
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
