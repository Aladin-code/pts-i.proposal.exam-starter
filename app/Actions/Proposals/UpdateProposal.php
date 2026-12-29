<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateProposal
{
    public function __construct(private EnsureProposalIsEditable $ensureEditable) {}

    /**
     * @param  array{title?: string, description?: string, grant_type?: string}  $data
     */
    public function handle(User $user, int|string $proposalId, array $data): Proposal
    {
        return DB::transaction(function () use ($user, $proposalId, $data): Proposal {
            $proposal = Proposal::query()
                ->visibleTo($user)
                ->lockForUpdate()
                ->findOrFail($proposalId);

            $this->ensureEditable->handle($proposal, $user);

            $proposal->fill(Arr::only($data, ['title', 'description', 'grant_type']));
            $proposal->save();

            return $proposal->refresh();
        });
    }
}
