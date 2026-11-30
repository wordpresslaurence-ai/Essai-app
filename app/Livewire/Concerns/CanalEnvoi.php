<?php

namespace App\Livewire\Concerns;

/**
 * Retient le canal choisi au clic (« Ouvrir WhatsApp » ou « Ouvrir ma
 * messagerie ») pour l'indiquer dans la trace gardée sur la fiche du contact.
 */
trait CanalEnvoi
{
    /** 'whatsapp', 'mail' ou '' (inconnu : message copié). */
    public string $canalEnvoi = '';

    /** Le titre de la trace, avec « (WhatsApp) » si le message est parti par WhatsApp. */
    protected function titreAvecCanal(string $titre, ?string $canal = null): string
    {
        $canal ??= $this->canalEnvoi;
        $this->canalEnvoi = '';

        return $canal === 'whatsapp' ? $titre.' '.\App\Models\Activite::SUFFIXE_WHATSAPP : $titre;
    }
}
