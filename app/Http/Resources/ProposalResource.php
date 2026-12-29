<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Proposal;
use App\Workflows\ProposalWorkflow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Proposal
 */
class ProposalResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'grant_type' => $this->grant_type->value,
            'division' => $this->division->value,
            'status' => $this->status->value,
            'proponent_id' => $this->proponent_id,
            'assigned_senior_officer_id' => $this->assigned_senior_officer_id,
            'assigned_project_manager_id' => $this->assigned_project_manager_id,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
            'allowed_transitions' => app(ProposalWorkflow::class)->allowedTransitions($this->resource, $request->user()),
        ];
    }
}
