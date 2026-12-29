<?php

declare(strict_types=1);

namespace App\Http\Requests\Proposals;

use App\Actions\Proposals\ViewProposal;
use App\Enums\ProposalStatus;
use App\Workflows\ProposalWorkflow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionProposalRequest extends FormRequest
{
    private ProposalStatus $fromStatus;

    public function authorize(ViewProposal $viewProposal, ProposalWorkflow $workflow): bool
    {
        $proposal = $viewProposal->handle($this->user(), $this->route('proposal'));
        $workflow->ensureCanTransition($proposal, $this->user(), $this->input('to'));
        $this->fromStatus = $proposal->status;

        return true;
    }

    public function rules(): array
    {
        $requiresComment = match ([$this->fromStatus, $this->input('to')]) {
            [ProposalStatus::SeniorOfficerReview, ProposalStatus::DivisionReview->value],
            [ProposalStatus::InHouseReview, ProposalStatus::ReturnedIncomplete->value],
            [ProposalStatus::RecommendedForApproval, ProposalStatus::Disapproved->value] => true,
            default => false,
        };

        return [
            'to' => ['required', Rule::enum(ProposalStatus::class)],
            'comment' => $requiresComment ? ['required', 'string', 'max:2000'] : ['nullable', 'string'],
            'senior_officer_id' => ['exclude_unless:to,senior-officer-review', 'required', 'integer'],
            'project_manager_id' => ['exclude_unless:to,assigned', 'required', 'integer'],
        ];
    }

    public function fromStatus(): ProposalStatus
    {
        return $this->fromStatus;
    }
}
