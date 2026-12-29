<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Proposal;
use App\Models\User;
use App\Workflows\ProposalWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EndorseProposal
{
    public function __construct(private ProposalWorkflow $workflow) {}

    /**
     * @param  array{to: string, senior_officer_id: int|string, comment?: string|null}  $data
     */
    public function handle(User $actor, int|string $proposalId, array $data): Proposal
    {
        return DB::transaction(function () use ($actor, $proposalId, $data): Proposal {
            $proposal = Proposal::query()
                ->visibleTo($actor)
                ->lockForUpdate()
                ->findOrFail($proposalId);

            $target = $this->workflow->ensureCanTransition($proposal, $actor, $data['to'] ?? null);

            if ($proposal->status !== ProposalStatus::DivisionReview || $target !== ProposalStatus::SeniorOfficerReview) {
                throw ValidationException::withMessages([
                    'to' => 'This action supports endorsing proposals for senior officer review.',
                ]);
            }

            $validated = Validator::make($data, [
                'senior_officer_id' => [
                    'required',
                    'integer',
                    Rule::exists('users', 'id')
                        ->where('role', Role::SeniorOfficer->value)
                        ->where('division', $proposal->division->value),
                ],
            ])->validate();

            $fromStatus = $proposal->status;
            $proposal->assigned_senior_officer_id = $validated['senior_officer_id'];
            $proposal->status = $target;
            $proposal->save();

            $proposal->activities()->create([
                'actor_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $target,
                'comment' => $data['comment'] ?? null,
            ]);

            return $proposal->refresh();
        });
    }
}
