<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\User;
use App\Workflows\ProposalWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReturnToDivisionChief
{
    public function __construct(private ProposalWorkflow $workflow) {}

    /**
     * @param  array{to: string, comment: string}  $data
     */
    public function handle(User $actor, int|string $proposalId, array $data): Proposal
    {
        return DB::transaction(function () use ($actor, $proposalId, $data): Proposal {
            $proposal = Proposal::query()
                ->visibleTo($actor)
                ->lockForUpdate()
                ->findOrFail($proposalId);

            $target = $this->workflow->ensureCanTransition($proposal, $actor, $data['to'] ?? null);

            if ($proposal->status !== ProposalStatus::SeniorOfficerReview || $target !== ProposalStatus::DivisionReview) {
                throw ValidationException::withMessages([
                    'to' => 'This action supports returning senior officer reviews to the division chief.',
                ]);
            }

            $comment = $data['comment'] ?? null;
            $validated = Validator::make([
                'comment' => is_string($comment) ? trim($comment) : $comment,
            ], [
                'comment' => ['required', 'string', 'max:2000'],
            ])->validate();

            $fromStatus = $proposal->status;
            $proposal->status = $target;
            $proposal->assigned_senior_officer_id = null;
            $proposal->save();

            $proposal->activities()->create([
                'actor_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $target,
                'comment' => $validated['comment'],
            ]);

            return $proposal->refresh();
        });
    }
}
