<?php

namespace App\Policies;

use App\Models\BusinessRule;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BusinessRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isStoreManager();
    }

    public function update(User $user, BusinessRule $rule): Response
    {
        return $user->isOwner()
            ? Response::allow()
            : Response::deny('Hanya Owner yang dapat mengubah aturan bisnis dan guardrail otonomi.');
    }
}
