<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->review = createInHouseProposalForTest();
    $this->path = '/api/v1/proposals/'.$this->review['proposal']->id.'/transitions';
});

it('recommends a reviewed proposal and enables the chief decision', function () {
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'recommended-for-approval', 'comment' => 'Review complete.'])
        ->assertOk()->assertJsonPath('status', 'recommended-for-approval')->assertJsonPath('allowed_transitions', []);
    $this->assertDatabaseCount('activities', 5);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $this->review['proposal']->id, 'actor_id' => $this->review['manager']->id,
        'from_status' => 'in-house-review', 'to_status' => 'recommended-for-approval', 'comment' => 'Review complete.',
    ]);
    app('auth')->forgetGuards();
    $chiefToken = $this->review['chief']->createToken('test')->plainTextToken;
    $this->withToken($chiefToken)->getJson('/api/v1/proposals/'.$this->review['proposal']->id)
        ->assertOk()->assertJsonPath('allowed_transitions', ['approved', 'disapproved']);
});

it('restricts recommendation to the assigned PM before payload validation', function (string $actor, int $expected) {
    $user = $actor === 'other_manager' ? User::factory()->projectManager()->create() : $this->review[$actor];
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'recommended-for-approval', 'comment' => []])->assertStatus($expected);
    $this->assertDatabaseCount('activities', 4);
})->with([['owner', 403], ['chief', 403], ['senior', 403], ['other_manager', 404]]);

it('prevents approval or disapproval directly from in-house review', function (string $target) {
    $token = $this->review['chief']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => $target])
        ->assertUnprocessable()->assertJsonValidationErrors(['to']);
    $this->assertDatabaseCount('activities', 4);
})->with(['approved', 'disapproved']);

it('allows recommendation without comment and rejects repeated recommendation', function () {
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'recommended-for-approval'])->assertOk();
    $this->postJson($this->path, ['to' => 'recommended-for-approval'])->assertUnprocessable();
    $this->assertDatabaseCount('activities', 5);
});

it('rolls back recommendation if activity storage fails', function () {
    $this->withoutExceptionHandling();
    $original = $this->review['proposal']->getAttributes();
    $token = $this->review['manager']->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Activity failed.'));
    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, ['to' => 'recommended-for-approval']))
            ->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }
    expect($this->review['proposal']->refresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('activities', 4);
});
