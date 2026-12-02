<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'billing_email', 'phone', 'currency',
        'subscription_status', 'monthly_fee_centimes', 'plan', 'trial_ends_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant): void {
            if ($tenant->trial_ends_at === null) {
                $tenant->trial_ends_at = now()->addDays(14);
            }
        });
    }

    public function setBillingEmailAttribute(?string $value): void
    {
        $this->attributes['billing_email'] = $value === null ? null : strtolower(trim($value));
    }

    protected function casts(): array
    {
        return ['monthly_fee_centimes' => 'integer', 'trial_ends_at' => 'datetime'];
    }
}
