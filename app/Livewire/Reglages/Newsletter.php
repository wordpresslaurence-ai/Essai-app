<?php

namespace App\Livewire\Reglages;

use App\Models\Contact;
use App\Models\Parametre;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Newsletter (étape A) : abonnés, et adresse secrète à coller dans l'action
 * « Webhook » du formulaire Kadence du site.
 */
#[Layout('layouts.app')]
class Newsletter extends Component
{
    use WithFileUploads;

    // Identité de la newsletter
    public string $expediteur = '';

    public string $boiteId = '';

    public string $signature = '';

    public string $adresse = '';

    public int $limiteJour = 70;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $logo = null;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $photo = null;

    public function mount(): void
    {
        $p = Parametre::instance();
        $this->expediteur = (string) ($p->newsletter_expediteur ?: 'Laurence · Home Harmony');
        $this->boiteId = (string) ($p->newsletter_boite_id ?: \App\Models\BoiteEmail::actives()->where('email', 'like', '%homeharmony%')->value('id') ?: '');
        $this->signature = (string) ($p->newsletter_signature ?: "Avec douceur,\nLaurence");
        $this->adresse = (string) $p->newsletter_adresse;
        $this->limiteJour = (int) ($p->newsletter_limite_jour ?: 70);
    }

    public function enregistrerIdentite(): void
    {
        $this->validate([
            'expediteur' => ['required', 'string', 'max:80'],
            'boiteId' => ['required', 'exists:boites_email,id'],
            'signature' => ['nullable', 'string', 'max:500'],
            'adresse' => ['nullable', 'string', 'max:200'],
            'limiteJour' => ['required', 'integer', 'min:1', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:8192'],
            'photo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:8192'],
        ], [
            'boiteId.required' => 'Choisis la boîte d’où partira la newsletter.',
        ]);

        $p = Parametre::instance();
        $maj = [
            'newsletter_expediteur' => trim($this->expediteur),
            'newsletter_boite_id' => (int) $this->boiteId,
            'newsletter_signature' => trim($this->signature) ?: null,
            'newsletter_adresse' => trim($this->adresse) ?: null,
            'newsletter_limite_jour' => $this->limiteJour,
        ];
        if ($this->logo) {
            $maj['newsletter_logo'] = \App\Services\Newsletter\ImagesNewsletter::enregistrer($this->logo);
        }
        if ($this->photo) {
            $maj['newsletter_photo'] = \App\Services\Newsletter\ImagesNewsletter::enregistrer($this->photo);
        }
        $p->update($maj);
        $this->reset('logo', 'photo');

        session()->flash('message', 'Identité de la newsletter enregistrée.');
    }

    /** Crée l'adresse, ou la remplace (l'ancienne cesse alors de fonctionner). */
    public function generer(): void
    {
        Parametre::instance()->update(['newsletter_jeton' => Str::random(40)]);
        session()->flash('message', 'Nouvelle adresse créée. Colle-la dans l’action « Webhook » de ton formulaire Kadence.');
    }

    public function render(): View
    {
        $jeton = Parametre::instance()->newsletter_jeton;

        return view('livewire.reglages.newsletter', [
            // « adresseWebhook » : $adresse est déjà l'adresse postale (propriété du composant).
            'adresseWebhook' => filled($jeton) ? route('webhooks.newsletter', $jeton) : null,
            'abonnes' => Contact::abonnesNewsletter()->count(),
            'desinscrits' => Contact::whereNotNull('newsletter_desinscrit_le')->count(),
            'recents' => Contact::abonnesNewsletter()->latest('newsletter_inscrit_le')->limit(8)->get(),
            'boites' => \App\Models\BoiteEmail::actives()->get(),
            'p' => Parametre::instance(),
        ]);
    }
}
