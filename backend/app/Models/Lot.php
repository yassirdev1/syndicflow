<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Lot extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'residence_id', 'reference', 'tantiemes', 'occupancy_status', 'renter_name', 'renter_phone', 'renter_email', 'payer_type'];

    protected $casts = ['tantiemes' => 'integer'];
}
