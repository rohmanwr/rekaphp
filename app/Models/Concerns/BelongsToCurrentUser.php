<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait BelongsToCurrentUser
{
    protected static function bootBelongsToCurrentUser(): void
    {
        static::addGlobalScope('current_user', function (Builder $builder): void {
            $user = Auth::user();

            if (!$user || strtolower($user->role ?? '') === 'admin') {
                return;
            }

            $builder->where(
                $builder->getModel()->qualifyColumn('user_id'),
                $user->getAuthIdentifier()
            );
        });

        static::creating(function (Model $model): void {
            $user = Auth::user();
            if (!$user) {
                return;
            }

            if (
                strtolower($user->role ?? '') !== 'admin'
                || !array_key_exists('user_id', $model->getAttributes())
            ) {
                $model->setAttribute('user_id', $user->getAuthIdentifier());
            }
        });
    }
}
