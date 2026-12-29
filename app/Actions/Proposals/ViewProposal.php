<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Models\Proposal;
use App\Models\User;

class ViewProposal
{
    public function handle(User $user, int|string $proposalId): Proposal
    {
        return Proposal::query()
            ->visibleTo($user)
            ->findOrFail($proposalId);
    }
}
