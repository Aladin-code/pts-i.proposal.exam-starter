<?php

declare(strict_types=1);

use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Proposal;
use App\Models\User;

function createProposalForListTest(User $owner, array $attributes = []): Proposal
{
    $proposal = new Proposal([
        'title' => 'Rice research',
        'description' => 'Study about flood-resistant rice.',
        'grant_type' => 'ips',
    ]);
    $proposal->proponent()->associate($owner);
    $proposal->division = $owner->division;
    $proposal->forceFill($attributes);
    $proposal->save();

    return $proposal->refresh();
}

it('lists only visible proposals for every role and division', function (Role $role, array $expectedTitles, Division $division) {
    $this->freezeTime();
    $actor = User::factory()->forDivision($division)->create(['role' => $role]);
    $owner = $role === Role::Proponent ? $actor : User::factory()->forDivision($division)->create();
    $colleague = User::factory()->forDivision($division)->create();
    $otherDivision = $division === Division::RICUD ? Division::RDMD : Division::RICUD;
    $outsider = User::factory()->forDivision($otherDivision)->create();
    $otherManager = User::factory()->projectManager()->forDivision($division)->create();

    createProposalForListTest($owner, ['title' => 'Owner draft']);
    createProposalForListTest($colleague, ['title' => 'Colleague draft']);
    createProposalForListTest($outsider, ['title' => 'Other division']);
    createProposalForListTest($owner, [
        'title' => 'Assigned to viewer',
        'assigned_project_manager_id' => $role === Role::ProjectManager ? $actor->id : null,
    ]);
    createProposalForListTest($owner, [
        'title' => 'Assigned to another manager',
        'assigned_project_manager_id' => $otherManager->id,
    ]);
    $token = $actor->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals')
        ->assertOk()
        ->assertJsonPath('data.*.title', $expectedTitles)
        ->assertJsonPath('meta.total', count($expectedTitles));
})->with([
    'proponent' => [Role::Proponent, ['Assigned to another manager', 'Assigned to viewer', 'Owner draft']],
    'chief' => [Role::DivisionChief, ['Assigned to another manager', 'Assigned to viewer', 'Colleague draft', 'Owner draft']],
    'senior officer' => [Role::SeniorOfficer, ['Assigned to another manager', 'Assigned to viewer', 'Colleague draft', 'Owner draft']],
    'project manager' => [Role::ProjectManager, ['Assigned to viewer']],
])->with([Division::RICUD, Division::RDMD]);

it('applies supplied filters together within the visibility scope', function (array $filters, array $expectedTitles) {
    $this->freezeTime();
    $owner = User::factory()->create();
    $other = User::factory()->create();
    createProposalForListTest($owner, ['title' => 'Rice draft']);
    createProposalForListTest($owner, ['title' => 'Rice policy', 'grant_type' => 'policy']);
    createProposalForListTest($owner, ['title' => 'Corn draft']);
    createProposalForListTest($owner, ['title' => 'Rice submitted', 'status' => ProposalStatus::DivisionReview]);
    createProposalForListTest($other, ['title' => 'Hidden Rice draft']);
    $token = $owner->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals?'.http_build_query($filters))
        ->assertOk()
        ->assertJsonPath('data.*.title', $expectedTitles)
        ->assertJsonPath('meta.total', count($expectedTitles));
})->with([
    'status' => [['status' => 'division-review'], ['Rice submitted']],
    'grant type' => [['grant_type' => 'policy'], ['Rice policy']],
    'title search' => [['q' => 'Rice'], ['Rice submitted', 'Rice policy', 'Rice draft']],
    'partial title search' => [['q' => 'orn'], ['Corn draft']],
    'combined filters' => [['status' => 'draft', 'grant_type' => 'ips', 'q' => 'Rice'], ['Rice draft']],
    'no matches' => [['q' => 'nonexistent'], []],
]);

it('searches the title when the search term is zero', function () {
    $owner = User::factory()->create();
    $match = createProposalForListTest($owner, ['title' => 'Study 0']);
    createProposalForListTest($owner, ['title' => 'Study 1', 'description' => 'Study 0']);
    $token = $owner->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals?q=0')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$match->id]);
});

it('orders newest first with a stable order for equal timestamps', function () {
    $owner = User::factory()->create();
    $older = createProposalForListTest($owner, ['created_at' => '2026-12-01 08:00:00']);
    $newer = createProposalForListTest($owner, ['created_at' => '2026-12-02 08:00:00']);
    $oldest = createProposalForListTest($owner, ['created_at' => '2026-11-01 08:00:00']);
    $sameTime = createProposalForListTest($owner, ['created_at' => '2026-12-02 08:00:00']);
    $token = $owner->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$sameTime->id, $newer->id, $older->id, $oldest->id]);
});

it('returns standard pagination metadata and preserves filters in page links', function () {
    $this->freezeTime();
    $owner = User::factory()->create();
    $ids = [];

    for ($index = 0; $index < 16; $index++) {
        $ids[] = createProposalForListTest($owner)->id;
    }

    $token = $owner->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/proposals')
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta'])
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.total', 16)
        ->assertJsonPath('meta.last_page', 2);

    $response = $this->getJson('/api/v1/proposals?status=draft&grant_type=ips&q=Rice&per_page=5&page=2')
        ->assertOk()
        ->assertJsonPath('data.*.id', array_slice(array_reverse($ids), 5, 5))
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', 16);

    parse_str(parse_url($response->json('links.next'), PHP_URL_QUERY), $nextPageQuery);
    expect($nextPageQuery)->toMatchArray([
        'status' => 'draft', 'grant_type' => 'ips', 'q' => 'Rice', 'per_page' => '5', 'page' => '3',
    ]);

    $this->getJson('/api/v1/proposals?per_page=100')->assertOk()->assertJsonCount(16, 'data');
    $this->getJson('/api/v1/proposals?page=100')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 16);
});

it('includes allowed transitions for the caller on each list item', function () {
    $this->freezeTime();
    $owner = User::factory()->create();
    $chief = User::factory()->divisionChief()->create();
    createProposalForListTest($owner);
    createProposalForListTest($owner, ['status' => ProposalStatus::DivisionReview]);
    $token = $chief->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals')
        ->assertOk()
        ->assertJsonPath('data.0.allowed_transitions', ['senior-officer-review'])
        ->assertJsonPath('data.1.allowed_transitions', []);
});

it('returns an empty paginator when there are no visible proposals', function () {
    $manager = User::factory()->projectManager()->create();
    createProposalForListTest(User::factory()->create());
    $token = $manager->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals')
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0)
        ->assertJsonPath('meta.per_page', 15);
});

it('rejects invalid list filters and pagination with validation errors', function (string $query, string $field) {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/proposals?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'invalid status' => ['status=unknown', 'status'],
    'empty status' => ['status=', 'status'],
    'array status' => ['status[]=draft', 'status'],
    'invalid grant' => ['grant_type=unknown', 'grant_type'],
    'empty grant' => ['grant_type=', 'grant_type'],
    'array grant' => ['grant_type[]=ips', 'grant_type'],
    'array search' => ['q[]=rice', 'q'],
    'empty search' => ['q=', 'q'],
    'zero page' => ['page=0', 'page'],
    'negative page' => ['page=-1', 'page'],
    'decimal page' => ['page=1.5', 'page'],
    'text page' => ['page=abc', 'page'],
    'array page' => ['page[]=1', 'page'],
    'empty page' => ['page=', 'page'],
    'zero page size' => ['per_page=0', 'per_page'],
    'negative page size' => ['per_page=-1', 'per_page'],
    'oversized page' => ['per_page=101', 'per_page'],
    'decimal page size' => ['per_page=1.5', 'per_page'],
    'text page size' => ['per_page=abc', 'per_page'],
    'array page size' => ['per_page[]=15', 'per_page'],
    'empty page size' => ['per_page=', 'per_page'],
]);

it('requires a valid bearer token to list proposals', function () {
    $this->getJson('/api/v1/proposals')->assertUnauthorized();
    $this->withToken('invalid-token')->getJson('/api/v1/proposals')->assertUnauthorized();
});
