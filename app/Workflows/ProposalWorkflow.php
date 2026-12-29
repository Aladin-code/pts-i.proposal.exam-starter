<?php

declare(strict_types=1);

namespace App\Workflows;

use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ProposalWorkflow
{
    public function ensureCanTransition(Proposal $proposal, User $actor, mixed $to): ProposalStatus
    {
        $target = is_string($to) ? ProposalStatus::tryFrom($to) : null;

        if ($target === null || ! in_array($target, $this->targets($proposal->status), true)) {
            throw ValidationException::withMessages([
                'to' => 'The selected transition is invalid for the current status.',
            ]);
        }

        if (! $this->canAct($proposal, $actor)) {
            throw new AuthorizationException;
        }

        return $target;
    }

    /**
     * @return list<ProposalStatus>
     */
    public function targets(ProposalStatus $status): array
    {
        return match ($status) {
            ProposalStatus::Draft => [ProposalStatus::DivisionReview],
            ProposalStatus::DivisionReview => [ProposalStatus::SeniorOfficerReview],
            ProposalStatus::SeniorOfficerReview => [ProposalStatus::Assigned, ProposalStatus::DivisionReview],
            ProposalStatus::Assigned, ProposalStatus::Resubmitted => [ProposalStatus::InHouseReview],
            ProposalStatus::InHouseReview => [ProposalStatus::ReturnedIncomplete, ProposalStatus::RecommendedForApproval],
            ProposalStatus::ReturnedIncomplete => [ProposalStatus::Resubmitted],
            ProposalStatus::RecommendedForApproval => [ProposalStatus::Approved, ProposalStatus::Disapproved],
            ProposalStatus::Approved, ProposalStatus::Disapproved => [],
        };
    }

    public function canAct(Proposal $proposal, User $actor): bool
    {
        return match ($proposal->status) {
            ProposalStatus::Draft, ProposalStatus::ReturnedIncomplete => $actor->role === Role::Proponent && $actor->id === $proposal->proponent_id,
            ProposalStatus::DivisionReview, ProposalStatus::RecommendedForApproval => $actor->role === Role::DivisionChief && $actor->division === $proposal->division,
            ProposalStatus::SeniorOfficerReview => $actor->role === Role::SeniorOfficer && $actor->id === $proposal->assigned_senior_officer_id
                && $actor->division === $proposal->division,
            ProposalStatus::Assigned, ProposalStatus::InHouseReview, ProposalStatus::Resubmitted => $actor->role === Role::ProjectManager && $actor->id === $proposal->assigned_project_manager_id
                && $actor->division === $proposal->division,
            ProposalStatus::Approved, ProposalStatus::Disapproved => false,
        };
    }

    /**
     * @return list<string>
     */
    public function allowedTransitions(Proposal $proposal, User $actor): array
    {
        if (! $this->canAct($proposal, $actor)) {
            return [];
        }

        return array_map(
            fn (ProposalStatus $status): string => $status->value,
            $this->targets($proposal->status),
        );
    }
}
