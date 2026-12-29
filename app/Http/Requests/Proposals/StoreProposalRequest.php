<?php

declare(strict_types=1);

namespace App\Http\Requests\Proposals;

use App\Enums\GrantType;
use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === Role::Proponent;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'grant_type' => ['required', Rule::enum(GrantType::class)],
        ];
    }
}
