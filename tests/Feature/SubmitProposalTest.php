<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->proposal = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ]);
});

it('submits an owned draft and records exactly one activity', function (Division $division) {
    $this->owner->division = $division;
    $this->owner->save();
    $this->proposal->division = $division;
    $this->proposal->save();
    $submittedAt = now()->startOfSecond();
    $this->travelTo($submittedAt);
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'division-review',
        'comment' => 'Submitted for review.',
    ])->assertOk()
        ->assertJsonPath('id', $this->proposal->id)
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('status', 'division-review')
        ->assertJsonPath('submitted_at', $submittedAt->toISOString())
        ->assertJsonPath('allowed_transitions', []);

    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id,
        'status' => 'division-review',
        'submitted_at' => $submittedAt->toDateTimeString(),
        'assigned_senior_officer_id' => null,
        'assigned_project_manager_id' => null,
    ]);
    $this->assertDatabaseCount('activities', 1);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $this->proposal->id,
        'actor_id' => $this->owner->id,
        'from_status' => 'draft',
        'to_status' => 'division-review',
        'comment' => 'Submitted for review.',
    ]);

    $chief = User::factory()->divisionChief()->forDivision($division)->create();
    $chiefToken = $chief->createToken('test')->plainTextToken;
    app('auth')->forgetGuards();

    $this->withToken($chiefToken)->getJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['senior-officer-review']);
})->with([Division::RICUD, Division::RDMD]);

it('accepts an optional comment when submitting', function (array $payload, ?string $expectedComment) {
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'division-review', ...$payload,
    ])->assertOk();

    $this->assertDatabaseCount('activities', 1);
    expect($this->proposal->activities()->sole()->comment)->toBe($expectedComment);
})->with([
    'omitted' => [[], null],
    'null' => [['comment' => null], null],
    'blank' => [['comment' => '   '], null],
    'provided' => [['comment' => 'Please review this proposal.'], 'Please review this proposal.'],
]);

it('checks visibility and actor permission before validating the comment', function (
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

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'division-review',
        'comment' => [],
    ])->assertStatus($expectedStatus);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 0);
})->with([
    'other same-division proponent' => [Role::Proponent, Division::RICUD, false, 404],
    'other-division proponent' => [Role::Proponent, Division::RDMD, false, 404],
    'same-division chief' => [Role::DivisionChief, Division::RICUD, false, 403],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, false, 404],
    'same-division senior officer' => [Role::SeniorOfficer, Division::RICUD, false, 403],
    'other-division senior officer' => [Role::SeniorOfficer, Division::RDMD, false, 404],
    'assigned manager' => [Role::ProjectManager, Division::RICUD, true, 403],
    'unassigned manager' => [Role::ProjectManager, Division::RICUD, false, 404],
]);

it('rejects invalid targets before validating other payload fields', function (array $payload) {
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        ...$payload, 'comment' => [],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['to'])
        ->assertJsonMissingValidationErrors(['comment']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 0);
})->with([
    'missing target' => [[]],
    'null target' => [['to' => null]],
    'array target' => [['to' => []]],
    'numeric target' => [['to' => 1]],
    'boolean target' => [['to' => true]],
    'unknown target' => [['to' => 'unknown']],
    'same status' => [['to' => 'draft']],
    'invalid jump' => [['to' => 'approved']],
]);

it('checks invalid edges before actor permission', function () {
    $chief = User::factory()->divisionChief()->create();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'approved', 'comment' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(['to']);

    $this->assertDatabaseCount('activities', 0);
});

it('checks visibility before invalid target and payload errors', function () {
    $chief = User::factory()->divisionChief()->forDivision(Division::RDMD)->create();
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'unknown', 'comment' => [],
    ])->assertNotFound();

    $this->assertDatabaseCount('activities', 0);
});

it('rejects transitions to draft from every non-draft status', function (ProposalStatus $status) {
    $this->proposal->status = $status;
    $this->proposal->save();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'draft',
    ])->assertUnprocessable()->assertJsonValidationErrors(['to']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 0);
})->with(array_filter(ProposalStatus::cases(), fn (ProposalStatus $status): bool => $status !== ProposalStatus::Draft));

it('rejects malformed comments for the permitted actor without changing the proposal', function () {
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'division-review', 'comment' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(['comment']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 0);
});

it('rejects repeated submission without changing the timestamp or adding activity', function () {
    $token = $this->owner->createToken('test')->plainTextToken;
    $path = '/api/v1/proposals/'.$this->proposal->id.'/transitions';

    $this->withToken($token)->postJson($path, ['to' => 'division-review'])->assertOk();
    $submittedAt = $this->proposal->refresh()->submitted_at->toISOString();
    $this->travel(1)->hours();

    $this->postJson($path, ['to' => 'division-review'])->assertUnprocessable();

    expect($this->proposal->refresh()->submitted_at->toISOString())->toBe($submittedAt);
    $this->assertDatabaseCount('activities', 1);
});

it('uses only the target and comment when submitting', function () {
    $other = User::factory()->create();
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'division-review',
        'title' => 'Overridden title',
        'status' => 'approved',
        'division' => 'RDMD',
        'proponent_id' => $other->id,
        'assigned_senior_officer_id' => $other->id,
        'assigned_project_manager_id' => $other->id,
        'submitted_at' => '2020-01-01T00:00:00Z',
    ])->assertOk()
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('status', 'division-review')
        ->assertJsonPath('division', 'RICUD')
        ->assertJsonPath('proponent_id', $this->owner->id)
        ->assertJsonPath('assigned_senior_officer_id', null)
        ->assertJsonPath('assigned_project_manager_id', null);
});

it('rolls back status and submission time when activity creation fails', function () {
    $this->withoutExceptionHandling();
    $token = $this->owner->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function () {
        throw new RuntimeException('Activity storage failed.');
    });

    try {
        expect(fn () => $this->withToken($token)->postJson(
            '/api/v1/proposals/'.$this->proposal->id.'/transitions',
            ['to' => 'division-review'],
        ))->toThrow(RuntimeException::class, 'Activity storage failed.');
    } finally {
        Event::forget($event);
    }

    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id, 'status' => 'draft', 'submitted_at' => null,
    ]);
    $this->assertDatabaseCount('activities', 0);
});

it('keeps later transitions pending after endorsement', function () {
    $senior = User::factory()->seniorOfficer()->create();
    $this->proposal->status = ProposalStatus::SeniorOfficerReview;
    $this->proposal->assignedSeniorOfficer()->associate($senior);
    $this->proposal->save();
    $token = $senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [
        'to' => 'assigned',
    ])->assertUnprocessable()->assertJsonValidationErrors(['to']);

    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id, 'status' => 'senior-officer-review']);
    $this->assertDatabaseCount('activities', 0);
});

it('requires authentication before transition checks', function () {
    $this->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [])->assertUnauthorized();
    $this->withToken('invalid-token')->postJson('/api/v1/proposals/'.$this->proposal->id.'/transitions', [])->assertUnauthorized();
});

it('returns 404 for a missing proposal before validating the request', function () {
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/proposals/999999/transitions', [])->assertNotFound();
});
