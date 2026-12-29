<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\EndorseProposal;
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
    $this->manager = User::factory()->projectManager()->create();
    $draft = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Rice research', 'description' => 'Research description', 'grant_type' => 'ips',
    ]);
    app(SubmitProposal::class)->handle($this->owner, $draft->id, ['to' => 'division-review']);
    $this->proposal = app(EndorseProposal::class)->handle($this->chief, $draft->id, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $this->senior->id,
    ]);
    $this->path = '/api/v1/proposals/'.$draft->id.'/transitions';
});

it('assigns a same-division project manager and records one new activity', function (Division $division) {
    foreach ([$this->owner, $this->chief, $this->senior, $this->manager] as $user) {
        $user->division = $division;
        $user->save();
    }

    $this->proposal->division = $division;
    $this->proposal->save();
    $submittedAt = $this->proposal->submitted_at->toISOString();
    $this->travel(1)->hours();
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'assigned',
        'project_manager_id' => $this->manager->id,
        'comment' => 'Assigned for in-house review.',
    ])->assertOk()
        ->assertJsonPath('status', 'assigned')
        ->assertJsonPath('assigned_project_manager_id', $this->manager->id)
        ->assertJsonPath('assigned_senior_officer_id', $this->senior->id)
        ->assertJsonPath('submitted_at', $submittedAt)
        ->assertJsonPath('allowed_transitions', []);

    $this->assertDatabaseCount('activities', 3);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $this->proposal->id,
        'actor_id' => $this->senior->id,
        'from_status' => 'senior-officer-review',
        'to_status' => 'assigned',
        'comment' => 'Assigned for in-house review.',
    ]);

    app('auth')->forgetGuards();
    $managerToken = $this->manager->createToken('test')->plainTextToken;
    $this->withToken($managerToken)->getJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['in-house-review']);

    app('auth')->forgetGuards();
    $otherManager = User::factory()->projectManager()->forDivision($division)->create();
    $otherToken = $otherManager->createToken('test')->plainTextToken;
    $this->withToken($otherToken)->getJson('/api/v1/proposals/'.$this->proposal->id)->assertNotFound();
})->with([Division::RICUD, Division::RDMD]);

it('validates project manager input without changing state', function (array $payload) {
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'assigned', ...$payload])
        ->assertUnprocessable()->assertJsonValidationErrors(['project_manager_id']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 2);
})->with([
    'missing' => [[]],
    'null' => [['project_manager_id' => null]],
    'array' => [['project_manager_id' => []]],
    'text' => [['project_manager_id' => 'invalid']],
    'decimal' => [['project_manager_id' => 1.5]],
    'nonexistent' => [['project_manager_id' => 999999]],
    'wrong payload key' => [['assigned_project_manager_id' => 4]],
]);

it('rejects a project manager selection with the wrong role or division', function (Role $role, Division $division) {
    $assignee = User::factory()->forDivision($division)->create(['role' => $role]);
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'assigned', 'project_manager_id' => $assignee->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['project_manager_id']);

    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id, 'status' => 'senior-officer-review', 'assigned_project_manager_id' => null,
    ]);
    $this->assertDatabaseCount('activities', 2);
})->with([
    'proponent' => [Role::Proponent, Division::RICUD],
    'chief' => [Role::DivisionChief, Division::RICUD],
    'senior' => [Role::SeniorOfficer, Division::RICUD],
    'other-division manager' => [Role::ProjectManager, Division::RDMD],
]);

it('requires the assigned senior officer before validating the assignee', function (Role $role, Division $division, int $status) {
    $actor = $role === Role::Proponent && $division === Division::RICUD
        ? $this->owner
        : User::factory()->forDivision($division)->create(['role' => $role]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'assigned'])
        ->assertStatus($status);

    $this->assertDatabaseCount('activities', 2);
})->with([
    'unassigned same-division senior' => [Role::SeniorOfficer, Division::RICUD, 403],
    'chief' => [Role::DivisionChief, Division::RICUD, 403],
    'owner' => [Role::Proponent, Division::RICUD, 403],
    'unassigned manager' => [Role::ProjectManager, Division::RICUD, 404],
    'other-division senior' => [Role::SeniorOfficer, Division::RDMD, 404],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, 404],
]);

it('checks the target edge before actor and assignee validation for assignment', function () {
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'approved'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to'])
        ->assertJsonMissingValidationErrors(['project_manager_id']);

    $this->assertDatabaseCount('activities', 2);
});

it('allows an optional comment and ignores protected fields when assigning', function () {
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'assigned',
        'project_manager_id' => $this->manager->id,
        'senior_officer_id' => $this->owner->id,
        'assigned_senior_officer_id' => $this->owner->id,
        'assigned_project_manager_id' => $this->chief->id,
        'title' => 'Overridden title',
        'division' => 'RDMD',
    ])->assertOk()
        ->assertJsonPath('assigned_senior_officer_id', $this->senior->id)
        ->assertJsonPath('assigned_project_manager_id', $this->manager->id)
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('division', 'RICUD');

    expect($this->proposal->activities()->latest('id')->firstOrFail()->comment)->toBeNull();
    $this->assertDatabaseCount('activities', 3);
});

it('rejects a malformed assignment comment without changing state', function () {
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'assigned', 'project_manager_id' => $this->manager->id, 'comment' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(['comment']);

    $this->assertDatabaseCount('activities', 2);
});

it('rejects repeated assignment with no additional activity', function () {
    $token = $this->senior->createToken('test')->plainTextToken;
    $body = ['to' => 'assigned', 'project_manager_id' => $this->manager->id];

    $this->withToken($token)->postJson($this->path, $body)->assertOk();
    $this->postJson($this->path, $body)->assertUnprocessable()->assertJsonValidationErrors(['to']);

    $this->assertDatabaseCount('activities', 3);
});

it('rolls back assignment and status when activity creation fails', function () {
    $this->withoutExceptionHandling();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->senior->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function () {
        throw new RuntimeException('Assignment activity failed.');
    });

    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, [
            'to' => 'assigned', 'project_manager_id' => $this->manager->id,
        ]))->toThrow(RuntimeException::class, 'Assignment activity failed.');
    } finally {
        Event::forget($event);
    }

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 2);
});
