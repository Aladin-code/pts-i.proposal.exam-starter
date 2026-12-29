<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\User;
use App\Workflows\ProposalWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecommendProposal
{
    public function __construct(private ProposalWorkflow $workflow) {}

    /**
     * @param  array{to: string, comment?: string|null}  $data
     */
    public function handle(User $actor, int|string $proposalId, array $data): Proposal
    {
        return DB::transaction(function () use ($actor, $proposalId, $data): Proposal {
            $proposal = Proposal::query()
                ->visibleTo($actor)
                ->lockForUpdate()
                ->findOrFail($proposalId);

            $target = $this->workflow->ensureCanTransition($proposal, $actor, $data['to'] ?? null);

            if ($proposal->status !== ProposalStatus::InHouseReview || $target !== ProposalStatus::RecommendedForApproval) {
                throw ValidationException::withMessages([
                    'to' => 'This action supports recommending proposals after in-house review.',
                ]);
            }

            $fromStatus = $proposal->status;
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
