<?php

namespace App\Livewire\Concerns;

use App\Models\Contact;
use App\Models\Encart;
use App\Models\EnvoiManuel;

/**
 * Préparer un message WhatsApp (encart + texte) et noter les envois faits à la
 * main (brique 019). Le CRM ouvre WhatsApp avec le texte ; c'est Laurence qui
 * envoie, puis note l'envoi pour l'historique et le calcul des relances.
 */
trait EnvoiWhatsapp
{
    /** Encart choisi (id), ou chaîne vide pour un message libre. */
    public string $waEncartId = '';

    public string $waTexte = '';

    public ?string $waNote = null;

    /** Le contact à qui l'on écrit. */
    abstract protected function contactWhatsapp(): ?Contact;

    public function updatedWaEncartId(): void
    {
        $encart = filled($this->waEncartId) ? Encart::find((int) $this->waEncartId) : null;
        $this->waTexte = $encart ? $encart->texteWhatsapp($this->contactWhatsapp()?->prenom) : '';
    }

    /** Note un envoi fait à la main : message ou vocal, sur WhatsApp, Instagram, LinkedIn… */
    public function noterEnvoiManuel(string $canal, bool $vocal = false): void
    {
        $contact = $this->contactWhatsapp();
        if (! $contact || ! array_key_exists($canal, EnvoiManuel::CANAUX)) {
            return;
        }

        $encart = ! $vocal && filled($this->waEncartId) ? Encart::find((int) $this->waEncartId) : null;

        $envoi = EnvoiManuel::create([
            'contact_id' => $contact->id,
            'canal' => $canal,
            'encart_id' => $encart?->id,
            'vocal' => $vocal,
            'texte' => $vocal ? null : (trim($this->waTexte) ?: null),
            'envoye_le' => now(),
        ]);

        // Le suivi reprend si la conversation avait été marquée « terminée ».
        if ($contact->suivi_pause_le !== null) {
            $contact->forceFill(['suivi_pause_le' => null])->save();
        }

        $this->reset('waEncartId', 'waTexte');
        $this->waNote = '✓ Noté : '.$envoi->resume().' le '.$envoi->envoye_le->format('d/m à H:i').'.';

        if (method_exists($this, 'apresEnvoiManuel')) {
            $this->apresEnvoiManuel();
        }
    }

    /** Encarts proposés dans le sélecteur. */
    protected function encartsWhatsapp()
    {
        return Encart::actifs()->orderBy('nom')->get();
    }
}
