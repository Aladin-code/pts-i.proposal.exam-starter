<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Division;
use App\Enums\GrantType;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'description', 'grant_type'])]
class Proposal extends Model
{
    #[Scope]
    protected function visibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            Role::Proponent => $query->where('proponent_id', $user->id),
            Role::DivisionChief, Role::SeniorOfficer => $query->where('division', $user->division->value),
            Role::ProjectManager => $query->where('assigned_project_manager_id', $user->id),
        };
    }

    protected function casts(): array
    {
        return [
            'grant_type' => GrantType::class,
            'division' => Division::class,
            'status' => ProposalStatus::class,
            'submitted_at' => 'datetime',
        ];
    }

    public function proponent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proponent_id');
    }

    public function assignedSeniorOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_senior_officer_id');
    }

    public function assignedProjectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_project_manager_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }
}
