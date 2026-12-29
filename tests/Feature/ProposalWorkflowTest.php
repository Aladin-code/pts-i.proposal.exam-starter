<?php

declare(strict_types=1);

use App\Enums\Division;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Proposal;
use App\Models\User;
use App\Workflows\ProposalWorkflow;

it('reports the available targets for the correct actor and rejects other actors', function (
    ProposalStatus $status,
    Role $role,
    int $actorId,
    array $expected,
) {
    $proposal = (new Proposal)->forceFill([
        'status' => $status,
        'division' => Division::RICUD,
        'proponent_id' => 1,
        'assigned_senior_officer_id' => 3,
        'assigned_project_manager_id' => 4,
    ]);
    $actor = (new User)->forceFill([
        'id' => $actorId,
        'role' => $role,
        'division' => Division::RICUD,
    ]);
    $workflow = new ProposalWorkflow;

    expect($workflow->allowedTransitions($proposal, $actor))->toBe($expected);

    $wrongRole = clone $actor;
    $wrongRole->role = $role === Role::Proponent ? Role::DivisionChief : Role::Proponent;

    expect($workflow->allowedTransitions($proposal, $wrongRole))->toBe([]);

    if ($role === Role::DivisionChief) {
        $actor->division = Division::RDMD;
    } else {
        $actor->id = 999;
    }

    expect($workflow->allowedTransitions($proposal, $actor))->toBe([]);
})->with([
    'owner submits' => [ProposalStatus::Draft, Role::Proponent, 1, ['division-review']],
    'chief endorses' => [ProposalStatus::DivisionReview, Role::DivisionChief, 2, ['senior-officer-review']],
    'senior assigns or returns' => [ProposalStatus::SeniorOfficerReview, Role::SeniorOfficer, 3, ['assigned', 'division-review']],
    'manager starts review' => [ProposalStatus::Assigned, Role::ProjectManager, 4, ['in-house-review']],
    'manager returns or recommends' => [ProposalStatus::InHouseReview, Role::ProjectManager, 4, ['returned-incomplete', 'recommended-for-approval']],
    'owner resubmits' => [ProposalStatus::ReturnedIncomplete, Role::Proponent, 1, ['resubmitted']],
    'manager resumes review' => [ProposalStatus::Resubmitted, Role::ProjectManager, 4, ['in-house-review']],
    'chief decides' => [ProposalStatus::RecommendedForApproval, Role::DivisionChief, 2, ['approved', 'disapproved']],
    'approved is terminal' => [ProposalStatus::Approved, Role::DivisionChief, 2, []],
    'disapproved is terminal' => [ProposalStatus::Disapproved, Role::DivisionChief, 2, []],
]);
