<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Texte d'un succès spécial créé dans l'administration (ceux du code se décrivent dans le code). */
class AchievementRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'label'       => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
            'icon'        => 'nullable|string|max:16',
            'hidden'      => 'boolean',
        ];
    }

    /** @return array{label: string, description: string, icon: string, hidden: bool} */
    public function text(): array
    {
        $icon = trim((string) $this->validated('icon'));

        return [
            'label'       => trim($this->validated('label')),
            'description' => trim((string) $this->validated('description')),
            'icon'        => $icon !== '' ? $icon : '🎖️',
            'hidden'      => $this->boolean('hidden'),
        ];
    }
}
