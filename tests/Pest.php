<?php

declare(strict_types=1);

use App\Actions\Proposals\AssignProjectManager;
use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\EndorseProposal;
use App\Actions\Proposals\StartInHouseReview;
use App\Actions\Proposals\SubmitProposal;
use App\Enums\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function createInHouseProposalForTest(Division $division = Division::RICUD): array
{
    $owner = User::factory()->forDivision($division)->create();
    $chief = User::factory()->divisionChief()->forDivision($division)->create();
    $senior = User::factory()->seniorOfficer()->forDivision($division)->create();
    $manager = User::factory()->projectManager()->forDivision($division)->create();
    $proposal = app(CreateProposal::class)->handle($owner, [
        'title' => 'Rice research', 'description' => 'Research description', 'grant_type' => 'ips',
    ]);
    app(SubmitProposal::class)->handle($owner, $proposal->id, ['to' => 'division-review']);
    app(EndorseProposal::class)->handle($chief, $proposal->id, [
        'to' => 'senior-officer-review', 'senior_officer_id' => $senior->id,
    ]);
    app(AssignProjectManager::class)->handle($senior, $proposal->id, [
        'to' => 'assigned', 'project_manager_id' => $manager->id,
    ]);
    $proposal = app(StartInHouseReview::class)->handle($manager, $proposal->id, ['to' => 'in-house-review']);

    return compact('owner', 'chief', 'senior', 'manager', 'proposal');
}
