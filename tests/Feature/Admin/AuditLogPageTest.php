<?php

use App\Models\AuditLog;
use App\Models\User;

it('shows recorded admin actions', function () {
    $admin = User::factory()->admin()->create();

    AuditLog::factory()->create([
        'user_id' => $admin->id,
        'action' => 'plan.created',
        'meta' => ['coins' => 300],
    ]);

    $this->actingAs($admin)
        ->get('/admin/audit-log')
        ->assertOk()
        ->assertSee('Audit log')
        ->assertSee('plan.created')
        ->assertSee($admin->email);
});

it('shows an empty state when nothing is recorded', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/audit-log')
        ->assertOk()
        ->assertSee('Nothing recorded yet');
});
