<?php

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
it('registers a new syndic tenant and authenticates its session', function () {
    $response = $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/'])->postJson('/api/v1/register', [
        'name' => 'Nadia Gestion', 'email' => '  NADIA@Example.Test  ', 'phone' => '0611223344', 'password' => 'A-Strong-Pass-2026',
        'password_confirmation' => 'A-Strong-Pass-2026', 'syndic_name' => 'Nadia Syndic Salé',
    ]);
    $response->assertCreated()->assertJsonPath('user.email', 'nadia@example.test')->assertJsonPath('user.name', 'Nadia Gestion')->assertJsonPath('user.phone', '0611223344');
    expect(Tenant::count())->toBe(1);
    expect(Tenant::first()->phone)->toBe('0611223344');
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/'])->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.tenant_id', $response->json('user.tenant_id'));
});
