<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'recipient_id',
    'role_target',
    'type',
    'title',
    'body',
    'action_url',
    'payload',
    'read_at',
])]
class AppNotification extends Model
{
    protected $table = 'notifications';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'read_at' => 'datetime',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * Scope notifications visible to a given authenticated staff user.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('recipient_id', $user->id)
                ->orWhere(function (Builder $q2) use ($user): void {
                    $q2->whereNull('recipient_id')
                        ->where('role_target', $user->role);
                });
        });
    }
}
