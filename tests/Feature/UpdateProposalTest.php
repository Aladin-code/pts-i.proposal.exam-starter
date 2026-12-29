<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\UpdateProposal;
use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->proposal = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ]);
});

it('updates any subset of editable fields on an owned draft', function (array $changes) {
    $token = $this->owner->createToken('test')->plainTextToken;
    $expected = array_replace([
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ], $changes);

    $response = $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, $changes)
        ->assertOk()
        ->assertJsonPath('id', $this->proposal->id)
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('allowed_transitions', ['division-review']);

    foreach ($expected as $field => $value) {
        $response->assertJsonPath($field, $value);
    }

    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id, ...$expected]);
    $this->assertDatabaseCount('activities', 0);
})->with([
    'title only' => [['title' => 'Updated research']],
    'description only' => [['description' => 'Updated description']],
    'grant only' => [['grant_type' => 'policy']],
    'all fields' => [['title' => 'Updated research', 'description' => 'Updated description', 'grant_type' => 'rdmd']],
    'empty patch' => [[]],
    'maximum lengths' => [['title' => str_repeat('a', 255), 'description' => str_repeat('a', 5000)]],
]);

it('allows an owner in RDMD to edit a draft', function () {
    $owner = User::factory()->forDivision(Division::RDMD)->create();
    $proposal = app(CreateProposal::class)->handle($owner, [
        'title' => 'RDMD research', 'description' => 'Research description', 'grant_type' => 'rdmd',
    ]);
    $token = $owner->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$proposal->id, ['title' => 'Updated RDMD research'])
        ->assertOk()
        ->assertJsonPath('title', 'Updated RDMD research')
        ->assertJsonPath('division', 'RDMD');
});

it('enforces visibility and role permissions before field validation', function (
    Role $role,
    Division $division,
    bool $assigned,
    int $expectedStatus,
) {
    $actor = User::factory()->forDivision($division)->create(['role' => $role]);

    if ($assigned) {
        $this->proposal->assignedProjectManager()->associate($actor);
        $this->proposal->save();
    }

    $originalAttributes = $this->proposal->getAttributes();
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, ['title' => ''])
        ->assertStatus($expectedStatus);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 0);
})->with([
    'other proponent in same division' => [Role::Proponent, Division::RICUD, false, 404],
    'other proponent in another division' => [Role::Proponent, Division::RDMD, false, 404],
    'same-division chief' => [Role::DivisionChief, Division::RICUD, false, 403],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, false, 404],
    'same-division senior officer' => [Role::SeniorOfficer, Division::RICUD, false, 403],
    'other-division senior officer' => [Role::SeniorOfficer, Division::RDMD, false, 404],
    'assigned manager' => [Role::ProjectManager, Division::RICUD, true, 403],
    'unassigned manager' => [Role::ProjectManager, Division::RICUD, false, 404],
]);

it('rejects every non-draft status before validating edit fields', function (ProposalStatus $status) {
    $this->proposal->status = $status;
    $this->proposal->save();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, ['title' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'])
        ->assertJsonMissingValidationErrors(['title']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
})->with(array_filter(ProposalStatus::cases(), fn (ProposalStatus $status): bool => $status !== ProposalStatus::Draft));

it('checks non-draft status before actor permission for visible proposals', function () {
    $chief = User::factory()->divisionChief()->create();
    $this->proposal->status = ProposalStatus::DivisionReview;
    $this->proposal->save();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, ['title' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'])
        ->assertJsonMissingValidationErrors(['title']);
});

it('returns 404 before status or payload errors for an out-of-scope proposal', function () {
    $this->proposal->status = ProposalStatus::Approved;
    $this->proposal->save();
    $chief = User::factory()->divisionChief()->forDivision(Division::RDMD)->create();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, ['title' => ''])
        ->assertNotFound();
});

it('validates supplied fields and preserves the entire proposal on failure', function (array $changes, string $field) {
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, $changes)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
})->with([
    'blank title' => [['title' => '   '], 'title'],
    'null title' => [['title' => null], 'title'],
    'non-string title' => [['title' => []], 'title'],
    'long title' => [['title' => str_repeat('a', 256)], 'title'],
    'blank description' => [['description' => '   '], 'description'],
    'null description' => [['description' => null], 'description'],
    'non-string description' => [['description' => []], 'description'],
    'long description with valid title' => [['title' => 'Updated title', 'description' => str_repeat('a', 5001)], 'description'],
    'invalid grant' => [['grant_type' => 'unknown'], 'grant_type'],
    'null grant' => [['grant_type' => null], 'grant_type'],
    'blank grant' => [['grant_type' => ''], 'grant_type'],
    'array grant' => [['grant_type' => []], 'grant_type'],
]);

it('ignores protected fields in an edit request', function () {
    $other = User::factory()->forDivision(Division::RDMD)->create();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/'.$this->proposal->id, [
        'title' => 'Updated research',
        'status' => 'approved',
        'division' => 'RDMD',
        'proponent_id' => $other->id,
        'assigned_senior_officer_id' => $other->id,
        'assigned_project_manager_id' => $other->id,
        'submitted_at' => '2026-12-01T00:00:00Z',
        'created_at' => '2026-01-01T00:00:00Z',
    ])->assertOk()
        ->assertJsonPath('title', 'Updated research')
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('division', 'RICUD')
        ->assertJsonPath('proponent_id', $this->owner->id)
        ->assertJsonPath('assigned_senior_officer_id', null)
        ->assertJsonPath('assigned_project_manager_id', null)
        ->assertJsonPath('submitted_at', null)
        ->assertJsonPath('created_at', $this->proposal->created_at->toISOString());
});

it('rechecks the saved status when the update action is called', function () {
    $this->proposal->status = ProposalStatus::DivisionReview;
    $this->proposal->save();

    expect(fn () => app(UpdateProposal::class)->handle($this->owner, $this->proposal->id, ['title' => 'Updated research']))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id, 'title' => 'Rice research', 'status' => 'division-review',
    ]);
});

it('requires authentication before edit access or validation', function () {
    $this->patchJson('/api/v1/proposals/'.$this->proposal->id, ['title' => ''])->assertUnauthorized();
    $this->withToken('invalid-token')->patchJson('/api/v1/proposals/'.$this->proposal->id, [])->assertUnauthorized();
});

it('returns 404 for a missing proposal before validating fields', function (Role $role) {
    $actor = User::factory()->create(['role' => $role]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/proposals/999999', ['title' => ''])->assertNotFound();
})->with(Role::cases());
