<?php

namespace App\Livewire\Reglages;

use App\Models\Contact;
use App\Models\Parametre;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Newsletter (étape A) : abonnés, et adresse secrète à coller dans l'action
 * « Webhook » du formulaire Kadence du site.
 */
#[Layout('layouts.app')]
class Newsletter extends Component
{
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
            'adresse' => filled($jeton) ? route('webhooks.newsletter', $jeton) : null,
            'abonnes' => Contact::abonnesNewsletter()->count(),
            'desinscrits' => Contact::whereNotNull('newsletter_desinscrit_le')->count(),
            'recents' => Contact::abonnesNewsletter()->latest('newsletter_inscrit_le')->limit(8)->get(),
        ]);
    }
}
