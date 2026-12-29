<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteProposal
{
    public function __construct(private EnsureProposalIsEditable $ensureEditable) {}

    public function handle(User $user, int|string $proposalId): void
    {
        DB::transaction(function () use ($user, $proposalId): void {
            $proposal = Proposal::query()
                ->visibleTo($user)
                ->lockForUpdate()
                ->findOrFail($proposalId);

            $this->ensureEditable->handle($proposal, $user, operation: 'deleted');

            $proposal->delete();
        });
    }
}
