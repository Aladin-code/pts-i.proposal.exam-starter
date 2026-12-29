<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\User;

it('applies role visibility when viewing a proposal', function (
    Role $role,
    bool $sameDivision,
    bool $owner,
    bool $assigned,
    int $expectedStatus,
    Division $division,
) {
    $proponent = User::factory()->forDivision($division)->create();
    $otherDivision = $division === Division::RICUD ? Division::RDMD : Division::RICUD;
    $actor = $owner ? $proponent : User::factory()->create([
        'role' => $role,
        'division' => $sameDivision ? $division : $otherDivision,
    ]);
    $proposal = app(CreateProposal::class)->handle($proponent, [
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ]);

    if ($assigned) {
        $proposal->assignedProjectManager()->associate($actor);
        $proposal->status = ProposalStatus::Assigned;
        $proposal->save();
    }

    $token = $actor->createToken('test')->plainTextToken;
    $response = $this->withToken($token)->getJson('/api/v1/proposals/'.$proposal->id);

    $response->assertStatus($expectedStatus);

    if ($expectedStatus === 200) {
        $expectedTransitions = match (true) {
            $owner => ['division-review'],
            $assigned => ['in-house-review'],
            default => [],
        };

        $response->assertJsonPath('id', $proposal->id)
            ->assertJsonPath('title', 'Rice research')
            ->assertJsonPath('division', $division->value)
            ->assertJsonPath('proponent_id', $proponent->id)
            ->assertJsonPath('allowed_transitions', $expectedTransitions);
    }

    $this->assertDatabaseCount('activities', 0);
})->with([
    'owner proponent' => [Role::Proponent, true, true, false, 200],
    'another proponent in the same division' => [Role::Proponent, true, false, false, 404],
    'another proponent in another division' => [Role::Proponent, false, false, false, 404],
    'same-division chief' => [Role::DivisionChief, true, false, false, 200],
    'other-division chief' => [Role::DivisionChief, false, false, false, 404],
    'same-division unassigned senior officer' => [Role::SeniorOfficer, true, false, false, 200],
    'other-division senior officer' => [Role::SeniorOfficer, false, false, false, 404],
    'assigned project manager' => [Role::ProjectManager, true, false, true, 200],
    'unassigned project manager in the same division' => [Role::ProjectManager, true, false, false, 404],
    'unassigned project manager in another division' => [Role::ProjectManager, false, false, false, 404],
])->with([Division::RICUD, Division::RDMD]);

it('requires a valid bearer token before looking up a proposal', function () {
    $this->getJson('/api/v1/proposals/1')->assertUnauthorized();
    $this->withToken('invalid-token')->getJson('/api/v1/proposals/1')->assertUnauthorized();
});

it('returns 404 for missing proposals for every role', function (Role $role) {
    $user = User::factory()->create(['role' => $role]);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals/999999')->assertNotFound();
})->with(Role::cases());

it('returns the resource fields without changing the proposal when viewed', function () {
    $owner = User::factory()->create();
    $proposal = app(CreateProposal::class)->handle($owner, [
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ]);
    $originalAttributes = $proposal->getAttributes();
    $token = $owner->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals/'.$proposal->id)
        ->assertOk()
        ->assertJsonStructure([
            'id', 'title', 'description', 'grant_type', 'division', 'status',
            'proponent_id', 'assigned_senior_officer_id', 'assigned_project_manager_id',
            'submitted_at', 'created_at', 'updated_at', 'allowed_transitions',
        ])
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('assigned_senior_officer_id', null)
        ->assertJsonPath('assigned_project_manager_id', null)
        ->assertJsonPath('submitted_at', null);

    expect($proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 0);
});
