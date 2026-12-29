<?php

declare(strict_types=1);

use App\Enums\Division;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->review = createInHouseProposalForTest();
    $this->path = '/api/v1/proposals/'.$this->review['proposal']->id.'/transitions';
});

it('returns an incomplete proposal with its assignments and submission time intact', function () {
    $proposal = $this->review['proposal'];
    $token = $this->review['manager']->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson($this->path, [
        'to' => 'returned-incomplete', 'comment' => '  Missing methodology.  ',
    ])->assertOk()
        ->assertJsonPath('status', 'returned-incomplete')
        ->assertJsonPath('assigned_project_manager_id', $this->review['manager']->id)
        ->assertJsonPath('assigned_senior_officer_id', $this->review['senior']->id)
        ->assertJsonPath('submitted_at', $proposal->submitted_at->toISOString())
        ->assertJsonPath('allowed_transitions', []);

    $this->assertDatabaseCount('activities', 5);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $proposal->id, 'actor_id' => $this->review['manager']->id,
        'from_status' => 'in-house-review', 'to_status' => 'returned-incomplete', 'comment' => 'Missing methodology.',
    ]);
    app('auth')->forgetGuards();
    $ownerToken = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($ownerToken)->getJson('/api/v1/proposals/'.$proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['resubmitted']);
});

it('requires a trimmed nonempty return comment with a maximum length', function (mixed $comment) {
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'returned-incomplete', 'comment' => $comment])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment']);
    $this->assertDatabaseCount('activities', 4);
    $this->assertDatabaseHas('proposals', ['id' => $this->review['proposal']->id, 'status' => 'in-house-review']);
})->with([[null], [''], ['   '], ["\t\n"], [[]], [123], [str_repeat('a', 2001)]]);

it('accepts a 2000-character incomplete-return comment', function () {
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'returned-incomplete', 'comment' => str_repeat('a', 2000)])
        ->assertOk();
});

it('checks the actor before the required incomplete comment', function (string $actor, int $expected) {
    $user = match ($actor) {
        'other_manager' => User::factory()->projectManager()->create(),
        'other_chief' => User::factory()->divisionChief()->forDivision(Division::RDMD)->create(),
        default => $this->review[$actor],
    };
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'returned-incomplete'])->assertStatus($expected);
    $this->assertDatabaseCount('activities', 4);
})->with([['owner', 403], ['chief', 403], ['senior', 403], ['other_manager', 404], ['other_chief', 404]]);

it('rejects a repeated incomplete return', function () {
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $body = ['to' => 'returned-incomplete', 'comment' => 'Missing methodology.'];
    $this->withToken($token)->postJson($this->path, $body)->assertOk();
    $this->postJson($this->path, $body)->assertUnprocessable();
    $this->assertDatabaseCount('activities', 5);
});

it('rolls back an incomplete return if activity insertion fails', function () {
    $this->withoutExceptionHandling();
    $original = $this->review['proposal']->getAttributes();
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Activity failed.'));
    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, [
            'to' => 'returned-incomplete', 'comment' => 'Missing methodology.',
        ]))->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }
    expect($this->review['proposal']->refresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('activities', 4);
});
