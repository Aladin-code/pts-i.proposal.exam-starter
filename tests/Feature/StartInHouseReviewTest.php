<?php

declare(strict_types=1);

use App\Actions\Proposals\AssignProjectManager;
use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\EndorseProposal;
use App\Actions\Proposals\SubmitProposal;
use App\Enums\Division;
use App\Enums\ProposalStatus;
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
    app(EndorseProposal::class)->handle($this->chief, $draft->id, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $this->senior->id,
    ]);
    $this->proposal = app(AssignProjectManager::class)->handle($this->senior, $draft->id, [
        'to' => 'assigned', 'project_manager_id' => $this->manager->id,
    ]);
    $this->path = '/api/v1/proposals/'.$draft->id.'/transitions';
});

it('starts the review as the assigned manager with one new activity', function (Division $division) {
    foreach ([$this->owner, $this->chief, $this->senior, $this->manager] as $user) {
        $user->division = $division;
        $user->save();
    }

    $this->proposal->division = $division;
    $this->proposal->save();
    $submittedAt = $this->proposal->submitted_at->toISOString();
    $this->travel(1)->hours();
    $token = $this->manager->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'in-house-review',
        'comment' => 'Starting the in-house review.',
        'title' => 'Overridden title',
        'assigned_project_manager_id' => $this->chief->id,
        'submitted_at' => '2020-01-01T00:00:00Z',
    ])->assertOk()
        ->assertJsonPath('status', 'in-house-review')
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('assigned_project_manager_id', $this->manager->id)
        ->assertJsonPath('assigned_senior_officer_id', $this->senior->id)
        ->assertJsonPath('submitted_at', $submittedAt)
        ->assertJsonPath('allowed_transitions', ['returned-incomplete', 'recommended-for-approval']);

    $this->assertDatabaseCount('activities', 4);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $this->proposal->id,
        'actor_id' => $this->manager->id,
        'from_status' => 'assigned',
        'to_status' => 'in-house-review',
        'comment' => 'Starting the in-house review.',
    ]);
})->with([Division::RICUD, Division::RDMD]);

it('accepts optional comments when starting review', function (array $payload, ?string $expected) {
    $token = $this->manager->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review', ...$payload])
        ->assertOk();

    expect($this->proposal->activities()->latest('id')->firstOrFail()->comment)->toBe($expected);
    $this->assertDatabaseCount('activities', 4);
})->with([
    'omitted' => [[], null],
    'null' => [['comment' => null], null],
    'blank' => [['comment' => '   '], null],
]);

it('checks visibility and manager assignment before payload validation', function (Role $role, Division $division, int $status) {
    $actor = $role === Role::Proponent && $division === Division::RICUD
        ? $this->owner
        : User::factory()->forDivision($division)->create(['role' => $role]);
    $originalAttributes = $this->proposal->getAttributes();
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review', 'comment' => []])
        ->assertStatus($status);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 3);
})->with([
    'owner' => [Role::Proponent, Division::RICUD, 403],
    'same-division chief' => [Role::DivisionChief, Division::RICUD, 403],
    'same-division senior' => [Role::SeniorOfficer, Division::RICUD, 403],
    'unassigned same-division manager' => [Role::ProjectManager, Division::RICUD, 404],
    'other-division manager' => [Role::ProjectManager, Division::RDMD, 404],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, 404],
]);

it('rejects invalid starting statuses before changing anything', function (ProposalStatus $status) {
    $this->proposal->status = $status;
    $this->proposal->save();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->manager->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review', 'comment' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to'])
        ->assertJsonMissingValidationErrors(['comment']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 3);
})->with([
    ProposalStatus::Draft,
    ProposalStatus::DivisionReview,
    ProposalStatus::SeniorOfficerReview,
    ProposalStatus::InHouseReview,
    ProposalStatus::ReturnedIncomplete,
    ProposalStatus::RecommendedForApproval,
    ProposalStatus::Approved,
    ProposalStatus::Disapproved,
]);

it('checks an invalid edge before actor permission when starting review', function () {
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'approved'])
        ->assertUnprocessable()->assertJsonValidationErrors(['to']);

    $this->assertDatabaseCount('activities', 3);
});

it('rejects malformed comments for the assigned manager', function () {
    $token = $this->manager->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review', 'comment' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment']);

    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id, 'status' => 'assigned']);
    $this->assertDatabaseCount('activities', 3);
});

it('rejects a repeated start with no additional activity', function () {
    $token = $this->manager->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review'])->assertOk();
    $this->postJson($this->path, ['to' => 'in-house-review'])->assertUnprocessable();

    $this->assertDatabaseCount('activities', 4);
});

it('rolls back the review status when activity creation fails', function () {
    $this->withoutExceptionHandling();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->manager->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function () {
        throw new RuntimeException('Review activity failed.');
    });

    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, [
            'to' => 'in-house-review',
        ]))->toThrow(RuntimeException::class, 'Review activity failed.');
    } finally {
        Event::forget($event);
    }

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 3);
});

it('uses the PM assignment for visibility and permission if the user division later changes', function () {
    $manager = $this->manager;
    $manager->division = Division::RDMD;
    $manager->save();
    $token = $manager->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['in-house-review']);
    $this->postJson($this->path, ['to' => 'in-house-review'])->assertOk();
});
