<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\SubmitProposal;
use App\Enums\Division;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->chief = User::factory()->divisionChief()->create();
    $this->senior = User::factory()->seniorOfficer()->create();
    $draft = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Rice research', 'description' => 'Research description', 'grant_type' => 'ips',
    ]);
    $this->proposal = app(SubmitProposal::class)->handle($this->owner, $draft->id, ['to' => 'division-review']);
    $this->path = '/api/v1/proposals/'.$draft->id.'/transitions';
});

it('endorses to a same-division senior officer with one new activity', function (Division $division) {
    foreach ([$this->owner, $this->chief, $this->senior] as $user) {
        $user->division = $division;
        $user->save();
    }

    $this->proposal->division = $division;
    $this->proposal->save();
    $submittedAt = $this->proposal->submitted_at->toISOString();
    $this->travel(1)->hours();
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'senior-officer-review',
        'senior_officer_id' => $this->senior->id,
        'comment' => 'Endorsed for review.',
    ])->assertOk()
        ->assertJsonPath('status', 'senior-officer-review')
        ->assertJsonPath('assigned_senior_officer_id', $this->senior->id)
        ->assertJsonPath('submitted_at', $submittedAt)
        ->assertJsonPath('allowed_transitions', []);

    $this->assertDatabaseCount('activities', 2);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $this->proposal->id,
        'actor_id' => $this->chief->id,
        'from_status' => 'division-review',
        'to_status' => 'senior-officer-review',
        'comment' => 'Endorsed for review.',
    ]);

    app('auth')->forgetGuards();
    $seniorToken = $this->senior->createToken('test')->plainTextToken;
    $this->withToken($seniorToken)->getJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['assigned', 'division-review']);

    app('auth')->forgetGuards();
    $otherSenior = User::factory()->seniorOfficer()->forDivision($division)->create();
    $otherToken = $otherSenior->createToken('test')->plainTextToken;
    $this->withToken($otherToken)->getJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', []);
})->with([Division::RICUD, Division::RDMD]);

it('validates the senior officer payload without changing state', function (array $payload) {
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'senior-officer-review', ...$payload])
        ->assertUnprocessable()->assertJsonValidationErrors(['senior_officer_id']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 1);
})->with([
    'missing' => [[]],
    'null' => [['senior_officer_id' => null]],
    'array' => [['senior_officer_id' => []]],
    'text' => [['senior_officer_id' => 'invalid']],
    'decimal' => [['senior_officer_id' => 1.5]],
    'zero' => [['senior_officer_id' => 0]],
    'nonexistent user' => [['senior_officer_id' => 999999]],
    'wrong payload key' => [['assigned_senior_officer_id' => 3]],
]);

it('rejects assignees with the wrong role or division', function (Role $role, Division $division) {
    $assignee = User::factory()->forDivision($division)->create(['role' => $role]);
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $assignee->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['senior_officer_id']);

    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id, 'status' => 'division-review', 'assigned_senior_officer_id' => null,
    ]);
    $this->assertDatabaseCount('activities', 1);
})->with([
    'proponent' => [Role::Proponent, Division::RICUD],
    'chief' => [Role::DivisionChief, Division::RICUD],
    'manager' => [Role::ProjectManager, Division::RICUD],
    'other-division senior' => [Role::SeniorOfficer, Division::RDMD],
]);

it('checks visibility and actor permission before assignee validation', function (Role $role, Division $division, int $status) {
    $actor = $role === Role::Proponent && $division === Division::RICUD
        ? $this->owner
        : User::factory()->forDivision($division)->create(['role' => $role]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'senior-officer-review'])
        ->assertStatus($status);

    $this->assertDatabaseCount('activities', 1);
    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id, 'status' => 'division-review']);
})->with([
    'owner' => [Role::Proponent, Division::RICUD, 403],
    'same-division senior' => [Role::SeniorOfficer, Division::RICUD, 403],
    'unassigned manager' => [Role::ProjectManager, Division::RICUD, 404],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, 404],
    'other-division proponent' => [Role::Proponent, Division::RDMD, 404],
]);

it('checks the target edge before actor and assignee validation', function () {
    $token = $this->owner->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'approved'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to'])
        ->assertJsonMissingValidationErrors(['senior_officer_id']);

    $this->assertDatabaseCount('activities', 1);
});

it('accepts endorsement without a comment and ignores protected fields', function () {
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'senior-officer-review',
        'senior_officer_id' => $this->senior->id,
        'title' => 'Overridden title',
        'status' => 'approved',
        'division' => 'RDMD',
        'proponent_id' => $this->chief->id,
        'assigned_project_manager_id' => $this->chief->id,
    ])->assertOk()
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('division', 'RICUD')
        ->assertJsonPath('proponent_id', $this->owner->id)
        ->assertJsonPath('assigned_project_manager_id', null);

    expect($this->proposal->activities()->latest('id')->firstOrFail()->comment)->toBeNull();
    $this->assertDatabaseCount('activities', 2);
});

it('rejects a malformed endorsement comment before changing state', function () {
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $this->senior->id, 'comment' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(['comment']);

    $this->assertDatabaseCount('activities', 1);
});

it('rejects repeated endorsement with no additional activity', function () {
    $token = $this->chief->createToken('test')->plainTextToken;
    $body = ['to' => 'senior-officer-review', 'senior_officer_id' => $this->senior->id];

    $this->withToken($token)->postJson($this->path, $body)->assertOk();
    $this->postJson($this->path, $body)->assertUnprocessable()->assertJsonValidationErrors(['to']);

    $this->assertDatabaseCount('activities', 2);
    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id, 'status' => 'senior-officer-review', 'assigned_senior_officer_id' => $this->senior->id,
    ]);
});

it('rolls back status and assignment when endorsement activity creation fails', function () {
    $this->withoutExceptionHandling();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->chief->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function () {
        throw new RuntimeException('Endorsement activity failed.');
    });

    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, [
            'to' => 'senior-officer-review', 'senior_officer_id' => $this->senior->id,
        ]))->toThrow(RuntimeException::class, 'Endorsement activity failed.');
    } finally {
        Event::forget($event);
    }

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 1);
});
