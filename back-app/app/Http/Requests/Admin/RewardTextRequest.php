<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Texte d'un succès ou d'un titre modifié depuis l'administration (nom, description, secret ;
 * icône pour un succès). L'accès est déjà réservé aux admins par la route (can:admin).
 */
class RewardTextRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'label'       => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
            'hidden'      => 'boolean',
            'icon'        => 'nullable|string|max:16',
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

    public function icon(): ?string
    {
        return trim((string) $this->validated('icon')) ?: null;
    }
}
