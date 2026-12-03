<?php

namespace App\Http\Requests\Admin;

use App\Rewards\TitleEffect;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Texte d'un titre créé dans l'administration (nom, description, secret, effet).
 * L'accès est déjà réservé aux admins par la route (can:admin).
 */
class TitleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'label'       => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
            'hidden'      => 'boolean',
            'effect'      => ['nullable', Rule::enum(TitleEffect::class)],
        ];
    }

    /** @return array{label: string, description: ?string, hidden: bool, effect: ?string} */
    public function text(): array
    {
        $description = trim((string) $this->validated('description'));

        return [
            'label'       => trim($this->validated('label')),
            'description' => $description !== '' ? $description : null,
            'hidden'      => $this->boolean('hidden'),
            'effect'      => $this->validated('effect') ?: null,
        ];
    }
}
