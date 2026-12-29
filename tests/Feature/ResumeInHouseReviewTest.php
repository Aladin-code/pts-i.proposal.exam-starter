<?php

declare(strict_types=1);

use App\Actions\Proposals\ResubmitProposal;
use App\Actions\Proposals\ReturnIncompleteProposal;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->review = createInHouseProposalForTest();
    $id = $this->review['proposal']->id;
    app(ReturnIncompleteProposal::class)->handle($this->review['manager'], $id, [
        'to' => 'returned-incomplete', 'comment' => 'Missing methodology.',
    ]);
    $this->review['proposal'] = app(ResubmitProposal::class)->handle($this->review['owner'], $id, ['to' => 'resubmitted']);
    $this->path = '/api/v1/proposals/'.$id.'/transitions';
});

it('resumes review as the original assigned manager with a single new activity', function () {
    $proposal = $this->review['proposal'];
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review'])
        ->assertOk()
        ->assertJsonPath('status', 'in-house-review')
        ->assertJsonPath('assigned_project_manager_id', $this->review['manager']->id)
        ->assertJsonPath('submitted_at', $proposal->submitted_at->toISOString())
        ->assertJsonPath('allowed_transitions', ['returned-incomplete', 'recommended-for-approval']);
    $this->assertDatabaseCount('activities', 7);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $proposal->id, 'actor_id' => $this->review['manager']->id,
        'from_status' => 'resubmitted', 'to_status' => 'in-house-review', 'comment' => null,
    ]);
    $this->postJson($this->path, ['to' => 'in-house-review'])->assertUnprocessable();
    $this->assertDatabaseCount('activities', 7);
});

it('enforces the original PM assignment on resumed review', function (string $actor, int $expected) {
    $user = $actor === 'other_manager' ? User::factory()->projectManager()->create() : $this->review[$actor];
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review', 'comment' => []])->assertStatus($expected);
    $this->assertDatabaseCount('activities', 6);
})->with([['owner', 403], ['chief', 403], ['senior', 403], ['other_manager', 404]]);

it('validates the optional resumed-review comment', function () {
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review', 'comment' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment']);
    $this->assertDatabaseCount('activities', 6);
});

it('rolls back resumed review if the activity cannot be recorded', function () {
    $this->withoutExceptionHandling();
    $original = $this->review['proposal']->getAttributes();
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Activity failed.'));
    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, ['to' => 'in-house-review']))
            ->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }
    expect($this->review['proposal']->refresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('activities', 6);
});
