<?php

namespace App\Policies;

use App\Models\BusinessRule;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BusinessRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isManager();
    }

    public function update(User $user, BusinessRule $rule): Response
    {
        return $user->isOwner()
            ? Response::allow()
            : Response::deny('Hanya Pemilik yang dapat mengubah kebijakan guardrail bisnis.');
    }
}
