<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class PaymentAllocation extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'payment_id', 'charge_call_item_id', 'amount_centimes'];

    protected $casts = ['amount_centimes' => 'integer'];
}
