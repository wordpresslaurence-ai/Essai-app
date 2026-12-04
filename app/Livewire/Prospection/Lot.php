<?php

namespace App\Livewire\Prospection;

use App\Models\Activite;
use App\Models\BoiteEmail;
use App\Models\Categorie;
use App\Models\LigneLotProspection;
use App\Models\LotProspection;
use App\Services\Email\DeposeBrouillon;
use App\Services\IA\AssistantIA;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

/**
 * Lot de mails de prospection : choix de l'offre et de la boîte, angle propre à
 * chaque contact, puis rédaction et dépôt dans les brouillons, un contact à la
 * fois (la page appelle « suivant » tant qu'il en reste). Rien n'est envoyé.
 */
#[Layout('layouts.app')]
class Lot extends Component
{
    public LotProspection $lot;

    public string $categorieId = '';

    public string $boiteId = '';

    /** @var array<int, string> Angle par ligne (id de ligne => angle). */
    public array $angles = [];

    public function mount(LotProspection $lot): void
    {
        $this->lot = $lot;
        $this->categorieId = (string) $lot->categorie_id;
        $this->boiteId = (string) $lot->boite_email_id;
        foreach ($lot->lignes as $ligne) {
            $this->angles[$ligne->id] = (string) $ligne->angle;
        }
    }

    public function retirer(int $ligneId): void
    {
        if ($this->lot->statut === LotProspection::PREPARATION) {
            $this->lot->lignes()->whereKey($ligneId)->delete();
            unset($this->angles[$ligneId]);
        }
    }

    /** Enregistre l'offre, la boîte et les angles, puis lance la préparation. */
    public function lancer(): void
    {
        $this->validate([
            'categorieId' => ['required', 'exists:categories,id'],
            'boiteId' => ['required', 'exists:boites_email,id'],
            'angles.*' => ['nullable', 'string', 'max:1500'],
        ], [
            'categorieId.required' => 'Choisis l’offre à présenter dans ce lot.',
            'boiteId.required' => 'Choisis la boîte où déposer les brouillons.',
        ]);

        $this->lot->update([
            'categorie_id' => (int) $this->categorieId,
            'boite_email_id' => (int) $this->boiteId,
            'statut' => LotProspection::EN_COURS,
        ]);

        foreach ($this->lot->lignes as $ligne) {
            if ($ligne->statut !== LotProspection::FAIT) {
                $ligne->update(['angle' => trim($this->angles[$ligne->id] ?? '') ?: null, 'statut' => LotProspection::ATTENTE, 'erreur' => null]);
            }
        }
    }

    /**
     * Rédige et dépose le brouillon du contact suivant. Retourne true s'il en
     * reste à préparer (la page rappelle alors cette méthode).
     */
    public function suivant(): bool
    {
        $this->lot->refresh();
        if ($this->lot->statut !== LotProspection::EN_COURS) {
            return false;
        }

        $ligne = $this->lot->prochaineLigne();
        if (! $ligne) {
            $this->lot->update(['statut' => LotProspection::TERMINE]);

            return false;
        }

        $this->preparer($ligne);

        // Trop d'erreurs à la suite (clé API, boîte…) : on s'arrête pour ne pas tout gâcher.
        $dernieres = $this->lot->lignes()->whereNotNull('traite_le')->reorder()->orderByDesc('traite_le')->orderByDesc('id')
            ->limit(LotProspection::ERREURS_A_LA_SUITE)->pluck('statut');
        if ($dernieres->count() === LotProspection::ERREURS_A_LA_SUITE && $dernieres->every(fn ($s) => $s === LotProspection::ERREUR)) {
            $this->lot->update(['statut' => LotProspection::PREPARATION]);

            return false;
        }

        if ($this->lot->lignes()->where('statut', LotProspection::ATTENTE)->exists()) {
            return true;
        }

        $this->lot->update(['statut' => LotProspection::TERMINE]);

        return false;
    }

    /** Met le lot en pause (la préparation reprend avec « Reprendre »). */
    public function pause(): void
    {
        if ($this->lot->statut === LotProspection::EN_COURS) {
            $this->lot->update(['statut' => LotProspection::PREPARATION]);
        }
    }

    /** Même rédaction que sur la fiche, puis dépôt dans les brouillons. */
    private function preparer(LigneLotProspection $ligne): void
    {
        $contact = $ligne->contact;

        try {
            if (! $contact || blank($contact->email) || $contact->emailInvalide() || $contact->ne_plus_contacter) {
                throw new \RuntimeException('Contact écarté : adresse manquante ou invalide, ou « Ne plus contacter ».');
            }

            $boite = BoiteEmail::findOrFail($this->lot->boite_email_id);
            $r = app(AssistantIA::class)->redigerProspection($contact, $ligne->angle, $this->lot->categorie_id, false);
            $corps = $contact->avecDesinscription($r->corps);
            $dossier = app(DeposeBrouillon::class)->deposer($boite, $contact->email, $r->objet, $corps);

            $ligne->update(['statut' => LotProspection::FAIT, 'objet' => mb_substr($r->objet, 0, 255), 'erreur' => null, 'traite_le' => now()]);

            Activite::create([
                'titre' => 'Brouillon de prospection déposé',
                'type' => Activite::TYPE_NOTE,
                'contact_id' => $contact->id,
                'terminee_at' => now(),
                'notes' => 'Dans « '.$dossier.' » de '.$boite->email." (lot de prospection).\n\nObjet : ".$r->objet."\n\n".$corps,
            ]);
        } catch (Throwable $e) {
            $ligne->update(['statut' => LotProspection::ERREUR, 'erreur' => mb_substr($e->getMessage(), 0, 500), 'traite_le' => now()]);
        }
    }

    /** Réessayer les contacts en erreur. */
    public function reessayer(): void
    {
        $this->lot->lignes()->where('statut', LotProspection::ERREUR)->update(['statut' => LotProspection::ATTENTE, 'erreur' => null, 'traite_le' => null]);
        $this->lot->update(['statut' => LotProspection::PREPARATION]);
    }

    public function render(): View
    {
        $this->lot->load(['lignes.contact', 'categorie', 'boite']);
        $lignes = $this->lot->lignes;

        return view('livewire.prospection.lot', [
            'lignes' => $lignes,
            'offres' => Categorie::with('pole')
                ->where(fn ($q) => $q->whereNotNull('offre')->orWhereNotNull('liens'))
                ->get()
                ->filter(fn ($c) => filled($c->offre) || ! empty($c->liens))
                ->sortBy(fn ($c) => $c->libelleComplet())
                ->values(),
            'boites' => BoiteEmail::actives()->get(),
            'compteurs' => [
                'total' => $lignes->count(),
                'faits' => $lignes->where('statut', LotProspection::FAIT)->count(),
                'erreurs' => $lignes->where('statut', LotProspection::ERREUR)->count(),
                'attente' => $lignes->where('statut', LotProspection::ATTENTE)->count(),
            ],
        ]);
    }
}
