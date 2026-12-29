<?php

declare(strict_types=1);

use App\Actions\Proposals\ReturnIncompleteProposal;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->review = createInHouseProposalForTest();
    $this->review['proposal'] = app(ReturnIncompleteProposal::class)->handle(
        $this->review['manager'], $this->review['proposal']->id,
        ['to' => 'returned-incomplete', 'comment' => 'Missing methodology.'],
    );
    $this->path = '/api/v1/proposals/'.$this->review['proposal']->id.'/transitions';
});

it('allows only the owner to resubmit while preserving submission time and assignments', function () {
    $proposal = $this->review['proposal'];
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, [
        'to' => 'resubmitted', 'comment' => 'Ready for another review.',
        'title' => 'Overridden title', 'assigned_project_manager_id' => $this->review['chief']->id,
    ])->assertOk()
        ->assertJsonPath('status', 'resubmitted')
        ->assertJsonPath('title', 'Rice research')
        ->assertJsonPath('submitted_at', $proposal->submitted_at->toISOString())
        ->assertJsonPath('assigned_project_manager_id', $this->review['manager']->id)
        ->assertJsonPath('allowed_transitions', []);
    $this->assertDatabaseCount('activities', 6);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $proposal->id, 'actor_id' => $this->review['owner']->id,
        'from_status' => 'returned-incomplete', 'to_status' => 'resubmitted', 'comment' => 'Ready for another review.',
    ]);
    app('auth')->forgetGuards();
    $managerToken = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($managerToken)->getJson('/api/v1/proposals/'.$proposal->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['in-house-review']);
});

it('allows resubmission without a comment and rejects a second resubmission', function () {
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'resubmitted'])->assertOk();
    expect($this->review['proposal']->activities()->latest('id')->firstOrFail()->comment)->toBeNull();
    $this->postJson($this->path, ['to' => 'resubmitted'])->assertUnprocessable();
    $this->assertDatabaseCount('activities', 6);
});

it('checks ownership and visibility before validating resubmission payload', function (string $actor, int $expected) {
    $user = match ($actor) {
        'other_owner' => User::factory()->create(),
        'other_manager' => User::factory()->projectManager()->create(),
        default => $this->review[$actor],
    };
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'resubmitted', 'comment' => []])->assertStatus($expected);
    $this->assertDatabaseCount('activities', 5);
})->with([['chief', 403], ['senior', 403], ['manager', 403], ['other_owner', 404], ['other_manager', 404]]);

it('validates an optional resubmission comment', function () {
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'resubmitted', 'comment' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment']);
    $this->assertDatabaseCount('activities', 5);
});

it('rolls back resubmission when activity insertion fails', function () {
    $this->withoutExceptionHandling();
    $original = $this->review['proposal']->getAttributes();
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Activity failed.'));
    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, ['to' => 'resubmitted']))
            ->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }
    expect($this->review['proposal']->refresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('activities', 5);
});
