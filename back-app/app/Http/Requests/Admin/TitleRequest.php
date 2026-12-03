<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Texte d'un titre créé dans l'administration (nom, description, secret).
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
        ];
    }

    /** @return array{label: string, description: ?string, hidden: bool} */
    public function text(): array
    {
        $description = trim((string) $this->validated('description'));

        return [
            'label'       => trim($this->validated('label')),
            'description' => $description !== '' ? $description : null,
            'hidden'      => $this->boolean('hidden'),
        ];
    }
}
