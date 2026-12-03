<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ChargeCall extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'residence_id', 'reference', 'period', 'due_date', 'total_amount_centimes', 'status', 'issued_at'];

    protected $casts = ['due_date' => 'date', 'issued_at' => 'datetime', 'total_amount_centimes' => 'integer'];
}
