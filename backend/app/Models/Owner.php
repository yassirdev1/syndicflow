<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Owner extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'full_name', 'email', 'phone'];
}
