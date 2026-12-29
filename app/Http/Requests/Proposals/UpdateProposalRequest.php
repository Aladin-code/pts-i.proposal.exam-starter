<?php

declare(strict_types=1);

namespace App\Http\Requests\Proposals;

use App\Actions\Proposals\EnsureProposalIsEditable;
use App\Actions\Proposals\ViewProposal;
use App\Enums\GrantType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProposalRequest extends FormRequest
{
    public function authorize(ViewProposal $viewProposal, EnsureProposalIsEditable $ensureEditable): bool
    {
        $proposal = $viewProposal->handle($this->user(), $this->route('proposal'));
        $ensureEditable->handle($proposal, $this->user());

        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'max:5000'],
            'grant_type' => ['sometimes', 'required', Rule::enum(GrantType::class)],
        ];
    }
}
