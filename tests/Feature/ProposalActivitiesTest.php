<?php

declare(strict_types=1);

use App\Actions\Proposals\CreateProposal;
use App\Enums\Division;
use App\Models\User;

beforeEach(function () {
    $this->review = createInHouseProposalForTest();
    $this->path = '/api/v1/proposals/'.$this->review['proposal']->id.'/activities';
});

it('returns activities oldest first with the required actor fields', function () {
    $activities = $this->review['proposal']->activities()->orderBy('id')->get();
    $activities[0]->created_at = now()->addDay();
    $activities[0]->save();
    $activities[3]->created_at = now()->subDay();
    $activities[3]->save();
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson($this->path)->assertOk()
        ->assertJsonPath('data.*.id', [$activities[3]->id, $activities[1]->id, $activities[2]->id, $activities[0]->id])
        ->assertJsonPath('data.0.actor', [
            'id' => $this->review['manager']->id, 'name' => $this->review['manager']->name, 'role' => 'project_manager',
        ])
        ->assertJsonStructure(['data' => [['id', 'actor' => ['id', 'name', 'role'], 'from_status', 'to_status', 'comment', 'created_at']]]);
});

it('applies proposal visibility before returning activities', function (string $actor, int $expected) {
    $user = match ($actor) {
        'other_owner' => User::factory()->create(),
        'other_manager' => User::factory()->projectManager()->create(),
        'other_chief' => User::factory()->divisionChief()->forDivision(Division::RDMD)->create(),
        'other_senior' => User::factory()->seniorOfficer()->forDivision(Division::RDMD)->create(),
        default => $this->review[$actor],
    };
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson($this->path)->assertStatus($expected);
})->with([
    ['owner', 200], ['chief', 200], ['senior', 200], ['manager', 200],
    ['other_owner', 404], ['other_manager', 404], ['other_chief', 404], ['other_senior', 404],
]);

it('returns an empty data array for a visible draft', function () {
    $draft = app(CreateProposal::class)->handle($this->review['owner'], [
        'title' => 'Draft', 'description' => 'Description', 'grant_type' => 'ips',
    ]);
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/proposals/'.$draft->id.'/activities')
        ->assertOk()->assertExactJson(['data' => []]);
});

it('requires authentication and returns 404 for missing proposals', function () {
    $this->getJson($this->path)->assertUnauthorized();
    $token = $this->review['owner']->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/proposals/999999/activities')->assertNotFound();
});
