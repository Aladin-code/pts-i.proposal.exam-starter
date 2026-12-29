<?php

declare(strict_types=1);

namespace App\Http\Requests\Proposals;

use App\Enums\GrantType;
use App\Enums\ProposalStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListProposalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(ProposalStatus::class)],
            'grant_type' => ['sometimes', Rule::enum(GrantType::class)],
            'q' => ['sometimes', 'string'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
