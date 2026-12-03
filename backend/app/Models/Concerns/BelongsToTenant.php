<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * @property int|null $tenant_id
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = Auth::user()?->tenant_id;
            if (! $tenantId) {
                $builder->whereRaw('1 = 0');

                return;
            }
            $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $tenantId);
        });
        static::creating(function (Model $model): void {
            if (app()->runningInConsole()) {
                return;
            }
            $tenantId = Auth::user()?->tenant_id;
            if (! $tenantId) {
                throw new LogicException('A tenant-authenticated user is required.');
            }
            if ($model->getAttribute('tenant_id') && (int) $model->getAttribute('tenant_id') !== (int) $tenantId) {
                throw new LogicException('Cross-tenant creation forbidden.');
            }
            $model->setAttribute('tenant_id', $tenantId);
        });
    }

    public function scopeForTenant(Builder $query, int $tenantId): Builder
    {
        return $query->where($query->getModel()->qualifyColumn('tenant_id'), $tenantId);
    }
}
