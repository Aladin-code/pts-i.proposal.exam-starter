<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->proposal = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ]);
});

it('deletes an owned draft with an empty 204 response', function (Division $division) {
    $this->owner->division = $division;
    $this->owner->save();
    $this->proposal->division = $division;
    $this->proposal->save();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertNoContent();

    $this->assertDatabaseMissing('proposals', ['id' => $this->proposal->id]);
    $this->assertDatabaseCount('activities', 0);
    $this->getJson('/api/v1/proposals/'.$this->proposal->id)->assertNotFound();
    $this->getJson('/api/v1/proposals')->assertOk()->assertJsonPath('data', []);
    $this->deleteJson('/api/v1/proposals/'.$this->proposal->id)->assertNotFound();
})->with([Division::RICUD, Division::RDMD]);

it('applies visibility and ownership checks before deleting', function (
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

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertStatus($expectedStatus);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
})->with([
    'another proponent in the same division' => [Role::Proponent, Division::RICUD, false, 404],
    'another proponent in another division' => [Role::Proponent, Division::RDMD, false, 404],
    'same-division chief' => [Role::DivisionChief, Division::RICUD, false, 403],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, false, 404],
    'same-division senior officer' => [Role::SeniorOfficer, Division::RICUD, false, 403],
    'other-division senior officer' => [Role::SeniorOfficer, Division::RDMD, false, 404],
    'assigned manager' => [Role::ProjectManager, Division::RICUD, true, 403],
    'unassigned manager' => [Role::ProjectManager, Division::RICUD, false, 404],
]);

it('rejects deletion in every non-draft status', function (ProposalStatus $status) {
    $this->proposal->status = $status;
    $this->proposal->save();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertUnprocessable()
        ->assertJsonPath('errors.status.0', 'Only draft proposals can be deleted.');

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
})->with(array_filter(ProposalStatus::cases(), fn (ProposalStatus $status): bool => $status !== ProposalStatus::Draft));

it('checks non-draft status before actor permission for a visible proposal', function () {
    $chief = User::factory()->divisionChief()->create();
    $this->proposal->status = ProposalStatus::DivisionReview;
    $this->proposal->save();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id]);
});

it('returns 404 before non-draft status errors for an out-of-scope proposal', function () {
    $chief = User::factory()->divisionChief()->forDivision(Division::RDMD)->create();
    $this->proposal->status = ProposalStatus::Approved;
    $this->proposal->save();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)->assertNotFound();

    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id]);
});

it('cascades deletion to related activities while preserving other proposals and users', function () {
    $activity = $this->proposal->activities()->create([
        'actor_id' => $this->owner->id,
        'from_status' => ProposalStatus::Draft,
        'to_status' => ProposalStatus::DivisionReview,
    ]);
    $otherProposal = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Other research', 'description' => 'Other description', 'grant_type' => 'policy',
    ]);
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)->assertNoContent();

    $this->assertDatabaseMissing('activities', ['id' => $activity->id]);
    $this->assertDatabaseHas('proposals', ['id' => $otherProposal->id]);
    $this->assertDatabaseHas('users', ['id' => $this->owner->id]);
});

it('preserves related activities when deletion is rejected', function () {
    $this->proposal->status = ProposalStatus::DivisionReview;
    $this->proposal->save();
    $activity = $this->proposal->activities()->create([
        'actor_id' => $this->owner->id,
        'from_status' => ProposalStatus::Draft,
        'to_status' => ProposalStatus::DivisionReview,
    ]);
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/'.$this->proposal->id)->assertUnprocessable();

    $this->assertDatabaseHas('activities', ['id' => $activity->id]);
    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id]);
});

it('requires authentication before looking up a proposal for deletion', function () {
    $this->deleteJson('/api/v1/proposals/'.$this->proposal->id)->assertUnauthorized();
    $this->withToken('invalid-token')->deleteJson('/api/v1/proposals/'.$this->proposal->id)->assertUnauthorized();

    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id]);
});

it('returns 404 for missing proposals for every role', function (Role $role) {
    $actor = User::factory()->create(['role' => $role]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/proposals/999999')->assertNotFound();
})->with(Role::cases());
