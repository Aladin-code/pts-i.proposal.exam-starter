<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class EnsureProposalIsEditable
{
    public function handle(Proposal $proposal, User $user, string $operation = 'edited'): void
    {
        if ($proposal->status !== ProposalStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => "Only draft proposals can be {$operation}.",
            ]);
        }

        if ($user->role !== Role::Proponent || $proposal->proponent_id !== $user->id) {
            throw new AuthorizationException;
        }
    }
}
