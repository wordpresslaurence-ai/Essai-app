<?php

namespace App\Livewire\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterEnvoi;
use App\Services\Newsletter\EnvoiNewsletter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Envoyer la newsletter : choix des destinataires, puis envoi un à un (page
 * ouverte), dans la limite d'envois par jour ; reprise le lendemain si besoin.
 */
#[Layout('layouts.app')]
class Envoi extends Component
{
    public Newsletter $newsletter;

    public bool $abonnes = true;

    public bool $participants = false;

    /** Dernier état de l'envoi : '', 'quota', 'termine' ou 'arret'. */
    public string $etat = '';

    public function mount(Newsletter $newsletter): void
    {
        $this->newsletter = $newsletter;
    }

    public function preparer(): void
    {
        $service = app(EnvoiNewsletter::class);
        if (! $this->newsletter->estBrouillon()) {
            return;
        }
        if ($service->destinataires($this->abonnes, $this->participants)->isEmpty()) {
            $this->addError('destinataires', 'Aucun destinataire avec ces choix.');

            return;
        }

        $service->preparer($this->newsletter, $this->abonnes, $this->participants);
        $this->newsletter->refresh();
    }

    /** Envoie au destinataire suivant ; true s'il faut continuer (la page rappelle la méthode). */
    public function suivant(): bool
    {
        $service = app(EnvoiNewsletter::class);
        $this->newsletter->refresh();
        if ($this->newsletter->statut !== Newsletter::EN_ENVOI) {
            return false;
        }

        $resultat = $service->envoyerSuivant($this->newsletter);
        $this->etat = $resultat === EnvoiNewsletter::ENVOYE ? '' : $resultat;
        $this->newsletter->refresh();

        return $resultat === EnvoiNewsletter::ENVOYE;
    }

    public function reessayer(): void
    {
        $this->newsletter->envois()->where('statut', NewsletterEnvoi::ERREUR)->update(['statut' => NewsletterEnvoi::ATTENTE, 'erreur' => null]);
        if ($this->newsletter->statut === Newsletter::ENVOYEE) {
            $this->newsletter->update(['statut' => Newsletter::EN_ENVOI]);
        }
        $this->etat = '';
    }

    public function render(): View
    {
        $service = app(EnvoiNewsletter::class);
        $envois = $this->newsletter->envois();
        $compte = fn (string $statut) => (clone $envois)->where('statut', $statut)->count();

        return view('livewire.newsletters.envoi', [
            'nbPrevus' => $this->newsletter->estBrouillon() ? $service->destinataires($this->abonnes, $this->participants)->count() : 0,
            'nbAbonnes' => $service->destinataires(true, false)->count(),
            'nbParticipants' => $service->destinataires(false, true)->count(),
            'compteurs' => [
                'total' => (clone $envois)->count(),
                'envoyes' => $compte(NewsletterEnvoi::ENVOYE),
                'attente' => $compte(NewsletterEnvoi::ATTENTE),
                'erreurs' => $compte(NewsletterEnvoi::ERREUR),
                'ecartes' => $compte(NewsletterEnvoi::ECARTE),
            ],
            'erreurs' => (clone $envois)->where('statut', NewsletterEnvoi::ERREUR)->with('contact')->limit(20)->get(),
            'quota' => $service->quotaRestant(),
            'reprise' => $service->prochaineReprise(),
            'testAJour' => $this->newsletter->test_envoye_le !== null && $this->newsletter->test_envoye_le->greaterThanOrEqualTo($this->newsletter->updated_at->copy()->subSeconds(5)),
        ]);
    }
}
