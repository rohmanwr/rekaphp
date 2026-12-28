<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

trait BelongsToInvoiceOwner
{
    protected static function bootBelongsToInvoiceOwner(): void
    {
        static::addGlobalScope('invoice_owner', function (Builder $builder): void {
            $user = Auth::user();

            if (!$user || strtolower($user->role ?? '') === 'admin') {
                return;
            }

            $builder->whereHas('invoice', function (Builder $invoiceQuery) use ($user): void {
                $invoiceQuery->where('user_id', $user->getAuthIdentifier());
            });
        });
    }
}
