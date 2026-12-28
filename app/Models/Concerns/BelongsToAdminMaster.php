<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait BelongsToAdminMaster
{
    protected static function bootBelongsToAdminMaster(): void
    {
        static::addGlobalScope('admin_master', function (Builder $builder): void {
            $user = Auth::user();

            if (!$user || strtolower($user->role ?? '') === 'admin') {
                return;
            }

            $builder->whereIn(
                $builder->getModel()->qualifyColumn('user_id'),
                User::query()->select('id')->whereRaw('LOWER(role) = ?', ['admin'])
            );
        });

        static::creating(function (Model $model): void {
            $user = Auth::user();

            if (!$user) {
                return;
            }

            if (strtolower($user->role ?? '') !== 'admin') {
                throw new AuthorizationException('Hanya admin yang dapat menambahkan data master.');
            }

            $model->setAttribute('user_id', $user->getAuthIdentifier());
        });
    }

    public function scopeSharedByAdmins(Builder $query): Builder
    {
        return $query->whereIn(
            $query->getModel()->qualifyColumn('user_id'),
            User::query()->select('id')->whereRaw('LOWER(role) = ?', ['admin'])
        );
    }
}
