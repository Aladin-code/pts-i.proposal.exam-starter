<?php

declare(strict_types=1);

use App\Enums\Division;
use App\Enums\GrantType;
use App\Enums\Role;
use App\Models\User;

it('creates a draft for a proponent with the required response fields', function (Division $division) {
    $user = User::factory()->forDivision($division)->create();
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withToken($token)->postJson('/api/v1/proposals', [
        'title' => 'Flood-resistant rice research',
        'description' => 'Study on rice varieties that survive flooding.',
        'grant_type' => 'ips',
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'id', 'title', 'description', 'grant_type', 'division', 'status',
            'proponent_id', 'assigned_senior_officer_id', 'assigned_project_manager_id',
            'submitted_at', 'created_at', 'updated_at', 'allowed_transitions',
        ])
        ->assertJsonPath('division', $division->value)
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('proponent_id', $user->id)
        ->assertJsonPath('assigned_senior_officer_id', null)
        ->assertJsonPath('assigned_project_manager_id', null)
        ->assertJsonPath('submitted_at', null)
        ->assertJsonPath('allowed_transitions', ['division-review']);

    $this->assertDatabaseHas('proposals', [
        'id' => $response->json('id'),
        'title' => 'Flood-resistant rice research',
        'description' => 'Study on rice varieties that survive flooding.',
        'grant_type' => 'ips',
        'division' => $division->value,
        'status' => 'draft',
        'proponent_id' => $user->id,
    ]);
    $this->assertDatabaseCount('activities', 0);
})->with([Division::RICUD, Division::RDMD]);

it('requires authentication to create proposals', function () {
    $this->postJson('/api/v1/proposals', [])->assertUnauthorized();

    $this->assertDatabaseCount('proposals', 0);
});

it('rejects other roles before validating proposal fields', function (Role $role) {
    $user = User::factory()->create(['role' => $role]);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals', [])->assertForbidden();

    $this->assertDatabaseCount('proposals', 0);
})->with([Role::DivisionChief, Role::SeniorOfficer, Role::ProjectManager]);

it('validates proposal input using Laravel validation errors', function (array $payload, array $errors) {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);

    $this->assertDatabaseCount('proposals', 0);
})->with([
    'missing fields' => [[], ['title', 'description', 'grant_type']],
    'blank title' => [['title' => '   ', 'description' => 'Research', 'grant_type' => 'ips'], ['title']],
    'long title' => [['title' => str_repeat('a', 256), 'description' => 'Research', 'grant_type' => 'ips'], ['title']],
    'non-string title' => [['title' => [], 'description' => 'Research', 'grant_type' => 'ips'], ['title']],
    'blank description' => [['title' => 'Research', 'description' => '   ', 'grant_type' => 'ips'], ['description']],
    'long description' => [['title' => 'Research', 'description' => str_repeat('a', 5001), 'grant_type' => 'ips'], ['description']],
    'non-string description' => [['title' => 'Research', 'description' => [], 'grant_type' => 'ips'], ['description']],
    'invalid grant' => [['title' => 'Research', 'description' => 'Research', 'grant_type' => 'unknown'], ['grant_type']],
]);

it('accepts each listed grant type and maximum field lengths', function (GrantType $grantType) {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals', [
        'title' => str_repeat('a', 255),
        'description' => str_repeat('a', 5000),
        'grant_type' => $grantType->value,
    ])->assertCreated()->assertJsonPath('grant_type', $grantType->value);
})->with(GrantType::cases());

it('derives protected fields from the user and creation rules', function () {
    $user = User::factory()->create();
    $other = User::factory()->forDivision(Division::RDMD)->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals', [
        'title' => 'Research',
        'description' => 'Research description',
        'grant_type' => 'ips',
        'proponent_id' => $other->id,
        'division' => 'RDMD',
        'status' => 'approved',
        'assigned_senior_officer_id' => $other->id,
        'assigned_project_manager_id' => $other->id,
        'submitted_at' => '2026-12-01T00:00:00Z',
    ])->assertCreated()
        ->assertJsonPath('proponent_id', $user->id)
        ->assertJsonPath('division', 'RICUD')
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('assigned_senior_officer_id', null)
        ->assertJsonPath('assigned_project_manager_id', null)
        ->assertJsonPath('submitted_at', null);

    $this->assertDatabaseHas('proposals', [
        'proponent_id' => $user->id,
        'division' => 'RICUD',
        'status' => 'draft',
        'assigned_senior_officer_id' => null,
        'assigned_project_manager_id' => null,
        'submitted_at' => null,
    ]);
});
