<?php

use App\Models\Residence;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
it('prevents tenant A from reading tenant B residences', function () {
    $a = Tenant::create(['name' => 'Syndic A', 'slug' => 'syndic-a']);
    $b = Tenant::create(['name' => 'Syndic B', 'slug' => 'syndic-b']);
    $user = User::create(['tenant_id' => $a->id, 'name' => 'Admin A', 'email' => 'admin-a@example.test', 'password' => bcrypt('secret-password'), 'role' => 'admin']);
    Residence::withoutGlobalScopes()->create(['tenant_id' => $a->id, 'name' => 'Résidence A', 'city' => 'Salé', 'total_tantiemes' => 10000]);
    Residence::withoutGlobalScopes()->create(['tenant_id' => $b->id, 'name' => 'Résidence B', 'city' => 'Rabat', 'total_tantiemes' => 10000]);
    $this->actingAs($user);
    expect(Residence::query()->pluck('name')->all())->toBe(['Résidence A']);
});
