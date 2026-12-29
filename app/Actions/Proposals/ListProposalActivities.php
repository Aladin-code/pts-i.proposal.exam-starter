<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ListProposalActivities
{
    public function __construct(private ViewProposal $viewProposal) {}

    /**
     * @return Collection<int, Activity>
     */
    public function handle(User $user, int|string $proposalId): Collection
    {
        $proposal = $this->viewProposal->handle($user, $proposalId);

        return $proposal->activities()
            ->with('actor:id,name,role')
            ->oldest()
            ->orderBy('id')
            ->get();
    }
}
