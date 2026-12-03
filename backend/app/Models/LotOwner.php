<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LotOwner extends Model
{
    use BelongsToTenant;

    protected $table = 'lot_owner';

    protected $fillable = ['tenant_id', 'lot_id', 'owner_id', 'is_primary'];

    protected $casts = ['is_primary' => 'boolean'];
}
