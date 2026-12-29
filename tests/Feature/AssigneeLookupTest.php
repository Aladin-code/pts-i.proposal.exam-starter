<?php

declare(strict_types=1);

use App\Enums\Division;
use App\Enums\Role;
use App\Models\User;

it('returns all same-division users with the required assignee role and fields', function (
    Role $actorRole,
    Role $assigneeRole,
    Division $division,
) {
    $actor = User::factory()->forDivision($division)->create(['role' => $actorRole]);
    $first = User::factory()->forDivision($division)->create(['role' => $assigneeRole, 'name' => 'Zara Reviewer']);
    $second = User::factory()->forDivision($division)->create(['role' => $assigneeRole, 'name' => 'Alex Reviewer']);
    $otherDivision = $division === Division::RICUD ? Division::RDMD : Division::RICUD;
    User::factory()->forDivision($otherDivision)->create(['role' => $assigneeRole]);

    foreach (Role::cases() as $role) {
        if ($role !== $assigneeRole) {
            User::factory()->forDivision($division)->create(['role' => $role]);
        }
    }

    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/assignees')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                ['id' => $first->id, 'name' => $first->name, 'role' => $assigneeRole->value, 'division' => $division->value],
                ['id' => $second->id, 'name' => $second->name, 'role' => $assigneeRole->value, 'division' => $division->value],
            ],
        ]);
})->with([
    'chief looks up senior officers' => [Role::DivisionChief, Role::SeniorOfficer],
    'senior officer looks up project managers' => [Role::SeniorOfficer, Role::ProjectManager],
])->with([Division::RICUD, Division::RDMD]);

it('rejects roles that cannot look up assignees', function (Role $role, Division $division) {
    $actor = User::factory()->forDivision($division)->create(['role' => $role]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/assignees')->assertForbidden();
})->with([Role::Proponent, Role::ProjectManager])->with([Division::RICUD, Division::RDMD]);

it('returns an empty list when eligible assignees exist only in another division', function (
    Role $actorRole,
    Role $assigneeRole,
    Division $division,
) {
    $actor = User::factory()->forDivision($division)->create(['role' => $actorRole]);
    $otherDivision = $division === Division::RICUD ? Division::RDMD : Division::RICUD;
    User::factory()->forDivision($otherDivision)->create(['role' => $assigneeRole]);
    User::factory()->forDivision($division)->create();
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/assignees')->assertOk()->assertExactJson(['data' => []]);
})->with([
    'chief' => [Role::DivisionChief, Role::SeniorOfficer],
    'senior officer' => [Role::SeniorOfficer, Role::ProjectManager],
])->with([Division::RICUD, Division::RDMD]);

it('derives the assignee role and division from the authenticated user', function () {
    $chief = User::factory()->divisionChief()->create();
    $senior = User::factory()->seniorOfficer()->create();
    User::factory()->projectManager()->forDivision(Division::RDMD)->create();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/assignees?division=RDMD&role=project_manager')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$senior->id]);
});

it('requires a valid bearer token to look up assignees', function () {
    $this->getJson('/api/v1/assignees')->assertUnauthorized();
    $this->withToken('invalid-token')->getJson('/api/v1/assignees')->assertUnauthorized();
});
