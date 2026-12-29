<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class CreateProposal
{
    /**
     * @param  array{title: string, description: string, grant_type: string}  $data
     */
    public function handle(User $proponent, array $data): Proposal
    {
        if ($proponent->role !== Role::Proponent) {
            throw new AuthorizationException;
        }

        $proposal = new Proposal([
            'title' => $data['title'],
            'description' => $data['description'],
            'grant_type' => $data['grant_type'],
        ]);

        $proposal->proponent()->associate($proponent);
        $proposal->division = $proponent->division;
        $proposal->status = ProposalStatus::Draft;
        $proposal->save();

        return $proposal->refresh();
    }
}
