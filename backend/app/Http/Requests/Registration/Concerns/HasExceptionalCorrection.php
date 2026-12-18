<?php

namespace App\Http\Requests\Registration\Concerns;

/** Champs de correction exceptionnelle (REGLES_METIER §7.9), réservés à la gestion sportive. */
trait HasExceptionalCorrection
{
    /** @return array<string, list<mixed>> */
    protected function correctionRules(): array
    {
        $manager = $this->user()?->isSportsManagement() ?? false;
        $confirmed = $this->boolean('exceptional_correction');

        return [
            'exceptional_correction' => [$manager ? 'sometimes' : 'prohibited', 'boolean'],
            'justification' => [$confirmed ? 'required' : 'prohibited', 'string', 'max:1000'],
        ];
    }

    /** Justification de la correction exceptionnelle confirmée, sinon null. */
    public function correctionJustification(): ?string
    {
        return $this->boolean('exceptional_correction') ? trim((string) $this->input('justification')) : null;
    }
}
