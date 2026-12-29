<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\EndorseProposal;
use App\Actions\Proposals\ReturnToDivisionChief;
use App\Actions\Proposals\SubmitProposal;
use App\Enums\Division;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->chief = User::factory()->divisionChief()->create();
    $this->senior = User::factory()->seniorOfficer()->create();
    $draft = app(CreateProposal::class)->handle($this->owner, [
        'title' => 'Rice research', 'description' => 'Research description', 'grant_type' => 'ips',
    ]);
    app(SubmitProposal::class)->handle($this->owner, $draft->id, ['to' => 'division-review']);
    $this->proposal = app(EndorseProposal::class)->handle($this->chief, $draft->id, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $this->senior->id,
    ]);
    $this->path = '/api/v1/proposals/'.$draft->id.'/transitions';
});

it('returns to the chief, clears the senior assignment and records one activity', function (Division $division) {
    foreach ([$this->owner, $this->chief, $this->senior] as $user) {
        $user->division = $division;
        $user->save();
    }

    $this->proposal->division = $division;
    $this->proposal->save();
    $submittedAt = $this->proposal->submitted_at->toISOString();
    $this->travel(1)->hours();
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'division-review',
        'comment' => '  Please clarify the proposal scope.  ',
        'from_status' => 'draft',
        'title' => 'Overridden title',
        'assigned_senior_officer_id' => $this->chief->id,
        'assigned_project_manager_id' => $this->chief->id,
    ])->assertOk()
        ->assertJsonPath('status', 'division-review')
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('assigned_senior_officer_id', null)
        ->assertJsonPath('assigned_project_manager_id', null)
        ->assertJsonPath('submitted_at', $submittedAt)
        ->assertJsonPath('allowed_transitions', []);

    $this->assertDatabaseCount('activities', 3);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $this->proposal->id,
        'actor_id' => $this->senior->id,
        'from_status' => 'senior-officer-review',
        'to_status' => 'division-review',
        'comment' => 'Please clarify the proposal scope.',
    ]);

    app('auth')->forgetGuards();
    $chiefToken = $this->chief->createToken('test')->plainTextToken;
    $this->withToken($chiefToken)->getJson('/api/v1/proposals/'.$this->proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['senior-officer-review']);
})->with([Division::RICUD, Division::RDMD]);

it('requires a nonempty comment of at most 2000 characters', function (array $payload) {
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->senior->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'division-review', ...$payload])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment']);

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 2);
})->with([
    'missing' => [[]],
    'null' => [['comment' => null]],
    'empty' => [['comment' => '']],
    'spaces' => [['comment' => '   ']],
    'tabs and newlines' => [['comment' => "\t\n\r "]],
    'array' => [['comment' => []]],
    'number' => [['comment' => 123]],
    'too long' => [['comment' => str_repeat('a', 2001)]],
]);

it('accepts a 2000-character return comment', function () {
    $token = $this->senior->createToken('test')->plainTextToken;
    $comment = str_repeat('a', 2000);

    $this->withToken($token)->postJson($this->path, ['to' => 'division-review', 'comment' => $comment])
        ->assertOk();

    expect($this->proposal->activities()->latest('id')->firstOrFail()->comment)->toBe($comment);
});

it('checks visibility and actor permission before the required comment', function (Role $role, Division $division, int $status) {
    $actor = $role === Role::Proponent && $division === Division::RICUD
        ? $this->owner
        : User::factory()->forDivision($division)->create(['role' => $role]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'division-review'])
        ->assertStatus($status);

    $this->assertDatabaseCount('activities', 2);
    $this->assertDatabaseHas('proposals', [
        'id' => $this->proposal->id,
        'status' => 'senior-officer-review',
        'assigned_senior_officer_id' => $this->senior->id,
    ]);
})->with([
    'unassigned same-division senior' => [Role::SeniorOfficer, Division::RICUD, 403],
    'same-division chief' => [Role::DivisionChief, Division::RICUD, 403],
    'owner' => [Role::Proponent, Division::RICUD, 403],
    'unassigned manager' => [Role::ProjectManager, Division::RICUD, 404],
    'other-division senior' => [Role::SeniorOfficer, Division::RDMD, 404],
    'other-division chief' => [Role::DivisionChief, Division::RDMD, 404],
]);

it('checks invalid edges before actor and comment requirements on a return', function () {
    $token = $this->chief->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, ['to' => 'approved'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to'])
        ->assertJsonMissingValidationErrors(['comment']);

    $this->assertDatabaseCount('activities', 2);
});

it('rejects repeated return without adding activity', function () {
    $token = $this->senior->createToken('test')->plainTextToken;
    $payload = ['to' => 'division-review', 'comment' => 'Please clarify the scope.'];

    $this->withToken($token)->postJson($this->path, $payload)->assertOk();
    $this->postJson($this->path, $payload)->assertUnprocessable()->assertJsonValidationErrors(['to']);

    $this->assertDatabaseCount('activities', 3);
});

it('allows re-endorsement while the previous senior officer loses permission', function () {
    $seniorToken = $this->senior->createToken('test')->plainTextToken;
    $returnPayload = ['to' => 'division-review', 'comment' => 'Please clarify the scope.'];
    $this->withToken($seniorToken)->postJson($this->path, $returnPayload)->assertOk();

    app('auth')->forgetGuards();
    $chiefToken = $this->chief->createToken('test')->plainTextToken;
    $newSenior = User::factory()->seniorOfficer()->create();
    $this->withToken($chiefToken)->postJson($this->path, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $newSenior->id,
    ])->assertOk()->assertJsonPath('assigned_senior_officer_id', $newSenior->id);

    app('auth')->forgetGuards();
    $this->withToken($seniorToken)->postJson($this->path, $returnPayload)->assertForbidden();

    app('auth')->forgetGuards();
    $newToken = $newSenior->createToken('test')->plainTextToken;
    $this->withToken($newToken)->postJson($this->path, $returnPayload)->assertOk();

    $this->assertDatabaseCount('activities', 5);
});

it('also enforces the trimmed comment rule when the action is called directly', function () {
    expect(fn () => app(ReturnToDivisionChief::class)->handle($this->senior, $this->proposal->id, [
        'to' => 'division-review', 'comment' => '   ',
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('activities', 2);
    $this->assertDatabaseHas('proposals', ['id' => $this->proposal->id, 'status' => 'senior-officer-review']);
});

it('rolls back the cleared assignment and status when activity insertion fails', function () {
    $this->withoutExceptionHandling();
    $originalAttributes = $this->proposal->getAttributes();
    $token = $this->senior->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function () {
        throw new RuntimeException('Return activity failed.');
    });

    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, [
            'to' => 'division-review', 'comment' => 'Please clarify the scope.',
        ]))->toThrow(RuntimeException::class, 'Return activity failed.');
    } finally {
        Event::forget($event);
    }

    expect($this->proposal->refresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('activities', 2);
});
