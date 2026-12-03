<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'owner_id', 'reference', 'paid_at', 'amount_centimes', 'method', 'payer_type', 'paid_by_name', 'paid_by_phone', 'status', 'notes'];

    protected $casts = ['paid_at' => 'date', 'amount_centimes' => 'integer'];
}
