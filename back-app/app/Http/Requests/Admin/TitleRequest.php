<?php

namespace App\Http\Requests\Admin;

use App\Rewards\TitleEffect;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Un titre dans l'administration : nom et effet visuel (les succès qui le donnent se règlent sur le succès).
 * L'accès est déjà réservé aux admins par la route (can:admin).
 */
class TitleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'label'  => 'required|string|max:60',
            'effect' => ['nullable', Rule::enum(TitleEffect::class)],
        ];
    }

    /** @return array{label: string, effect: ?string} */
    public function text(): array
    {
        return [
            'label'  => trim($this->validated('label')),
            'effect' => $this->validated('effect') ?: null,
        ];
    }
}
