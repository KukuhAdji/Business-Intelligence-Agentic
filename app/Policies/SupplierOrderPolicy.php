<?php

namespace App\Policies;

use App\Models\SupplierOrder;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SupplierOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isManager();
    }

    public function dispatch(User $user, SupplierOrder $order): Response
    {
        return $user->isOwner()
            ? Response::allow()
            : Response::deny('Hanya Pemilik yang dapat memerintahkan pengiriman PO ke mitra pemasok.');
    }

    public function switchSupplier(User $user, SupplierOrder $order): Response
    {
        return $user->isOwner()
            ? Response::allow()
            : Response::deny('Hanya Pemilik yang dapat mengalihkan pesanan ke mitra pemasok cadangan.');
    }

    public function receive(User $user, SupplierOrder $order): Response
    {
        return ($user->isOwner() || $user->isManager())
            ? Response::allow()
            : Response::deny('Hanya Manager atau Pemilik yang dapat mencatat penerimaan barang PO.');
    }
}
