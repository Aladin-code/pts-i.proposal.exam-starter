<?php

declare(strict_types=1);

use App\Actions\Proposals\RecommendProposal;
use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->review = createInHouseProposalForTest();
    $this->review['proposal'] = app(RecommendProposal::class)->handle(
        $this->review['manager'], $this->review['proposal']->id, ['to' => 'recommended-for-approval'],
    );
    $this->path = '/api/v1/proposals/'.$this->review['proposal']->id.'/transitions';
});

it('approves a recommended proposal with one new activity', function () {
    $proposal = $this->review['proposal'];
    $token = $this->review['chief']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'approved', 'comment' => 'Approved following review.'])
        ->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('allowed_transitions', [])
        ->assertJsonPath('submitted_at', $proposal->submitted_at->toISOString());
    $this->assertDatabaseCount('activities', 6);
    $this->assertDatabaseHas('activities', [
        'proposal_id' => $proposal->id, 'actor_id' => $this->review['chief']->id,
        'from_status' => 'recommended-for-approval', 'to_status' => 'approved', 'comment' => 'Approved following review.',
    ]);
});

it('checks the approving chief before validating the payload', function (string $actor, int $expected) {
    $user = $actor === 'other_chief'
        ? User::factory()->divisionChief()->forDivision(Division::RDMD)->create()
        : $this->review[$actor];
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'approved', 'comment' => []])->assertStatus($expected);
    $this->assertDatabaseCount('activities', 5);
})->with([['owner', 403], ['senior', 403], ['manager', 403], ['other_chief', 404]]);

it('rejects every transition from approved for each visible role', function (string $actor) {
    $chiefToken = $this->review['chief']->createToken('test')->plainTextToken;
    $this->withToken($chiefToken)->postJson($this->path, ['to' => 'approved'])->assertOk();
    app('auth')->forgetGuards();
    $token = $this->review[$actor]->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/proposals/'.$this->review['proposal']->id)
        ->assertOk()->assertJsonPath('allowed_transitions', []);
    foreach (ProposalStatus::cases() as $target) {
        $this->postJson($this->path, ['to' => $target->value])->assertUnprocessable()->assertJsonValidationErrors(['to']);
    }
    $this->assertDatabaseCount('activities', 6);
})->with(['owner', 'chief', 'senior', 'manager']);

it('validates a supplied optional approval comment', function () {
    $token = $this->review['chief']->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson($this->path, ['to' => 'approved', 'comment' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment']);
    $this->assertDatabaseCount('activities', 5);
});

it('rolls back approval if activity insertion fails', function () {
    $this->withoutExceptionHandling();
    $original = $this->review['proposal']->getAttributes();
    $token = $this->review['chief']->createToken('test')->plainTextToken;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Activity failed.'));
    try {
        expect(fn () => $this->withToken($token)->postJson($this->path, ['to' => 'approved']))->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }
    expect($this->review['proposal']->refresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('activities', 5);
});
