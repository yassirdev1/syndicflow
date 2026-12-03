<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ChargeCallItem extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'charge_call_id', 'lot_id', 'tantiemes_snapshot', 'amount_centimes', 'paid_centimes'];

    protected $casts = ['tantiemes_snapshot' => 'integer', 'amount_centimes' => 'integer', 'paid_centimes' => 'integer'];
}
