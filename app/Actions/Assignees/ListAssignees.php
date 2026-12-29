<?php

declare(strict_types=1);

namespace App\Actions\Assignees;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;

class ListAssignees
{
    /**
     * @return Collection<int, User>
     */
    public function handle(User $user): Collection
    {
        $assigneeRole = match ($user->role) {
            Role::DivisionChief => Role::SeniorOfficer,
            Role::SeniorOfficer => Role::ProjectManager,
            default => throw new AuthorizationException,
        };

        return User::query()
            ->where('role', $assigneeRole->value)
            ->where('division', $user->division->value)
            ->orderBy('id')
            ->get(['id', 'name', 'role', 'division']);
    }
}
