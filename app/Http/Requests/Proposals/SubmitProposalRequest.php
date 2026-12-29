<?php

declare(strict_types=1);

namespace App\Http\Requests\Proposals;

use App\Actions\Proposals\ViewProposal;
use App\Enums\ProposalStatus;
use App\Workflows\ProposalWorkflow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitProposalRequest extends FormRequest
{
    public function authorize(ViewProposal $viewProposal, ProposalWorkflow $workflow): bool
    {
        $proposal = $viewProposal->handle($this->user(), $this->route('proposal'));
        $workflow->ensureCanTransition($proposal, $this->user(), $this->input('to'));

        return true;
    }

    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(ProposalStatus::class)],
            'comment' => ['nullable', 'string'],
        ];
    }
}
