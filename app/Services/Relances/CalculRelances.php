<?php

namespace App\Services\Relances;

use App\Models\Contact;
use App\Models\Email;
use App\Models\Parametre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Calcule, à partir des e-mails synchronisés et des envois notés à la main
 * (WhatsApp, vocal…), les contacts à suivre :
 *  - « réponses dues » : le dernier message est ENTRANT (le client attend une réponse) ;
 *  - « à relancer »     : le dernier message est SORTANT et date de plus de N jours.
 * Logique locale, sans IA ni réseau.
 */
class CalculRelances
{
    /** Délai (jours) au-delà duquel un message sortant sans réponse devient « à relancer ». */
    private int $delaiJours;

    /** Pôle sur lequel restreindre les contacts (null = tous les pôles). */
    private ?int $poleId;

    /** Mémoïsation : le calcul (lourd) n'est fait qu'une fois par instance. */
    private ?Collection $lignesCache = null;

    /** Relances au plus : au-delà, le contact passe dans « sans réponse » (plus proposé). */
    private int $relanceMax;

    public function __construct(?int $delaiJours = null, ?int $poleId = null, ?int $relanceMax = null)
    {
        $this->delaiJours = $delaiJours ?? Parametre::instance()->relance_delai_jours ?? 5;
        $this->poleId = $poleId;
        $this->relanceMax = $relanceMax ?? Parametre::instance()->relance_max ?? 3;
    }

    /**
     * Le client a écrit en dernier : une réponse est attendue (prioritaire).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function reponsesDues(): Collection
    {
        return $this->lignes()
            ->filter(fn ($l) => $l['entrant'])
            ->values();
    }

    /**
     * Laurence a écrit en dernier (mail, ou envoi noté à la main : WhatsApp,
     * vocal…) et le délai est dépassé : à relancer.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function aRelancer(): Collection
    {
        $limite = Carbon::now()->subDays($this->delaiJours);

        return $this->lignes()
            ->filter(fn ($l) => ! $l['entrant'] && $l['date'] !== null && $l['date']->lessThan($limite)
                && $this->relancable($l)
                && $l['relances'] < $this->relanceMax)
            ->values();
    }

    /**
     * Relancés le nombre maximum de fois, toujours sans réponse : plus proposés dans
     * « À relancer » (pour ne pas relancer sans fin), mais gardés sous les yeux.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function sansReponse(): Collection
    {
        $limite = Carbon::now()->subDays($this->delaiJours);

        return $this->lignes()
            ->filter(fn ($l) => ! $l['entrant'] && $l['date'] !== null && $l['date']->lessThan($limite)
                && $this->relancable($l)
                && $l['relances'] >= $this->relanceMax)
            ->values();
    }

    /**
     * Pas de relance pour qui ne veut plus être contacté, ni par mail quand son
     * adresse ne fonctionne pas (avis de non-remise, domaine inexistant) : la
     * relance n'arriverait pas. Un échange noté à la main (WhatsApp…) reste relançable.
     */
    private function relancable(array $l): bool
    {
        return ! $l['contact']->ne_plus_contacter
            && ! ($l['par_mail'] && $l['contact']->emailInvalide());
    }

    public function relanceMax(): int
    {
        return $this->relanceMax;
    }

    /**
     * Dernier échange par contact, du plus ancien au plus récent. Chaque ligne :
     *  - contact ;
     *  - dernier : le dernier e-mail (null si aucun) ;
     *  - entrant : le contact a écrit en dernier ;
     *  - par_mail : le dernier échange est un e-mail (pas un envoi noté à la main) ;
     *  - date, libelle : date et résumé du dernier échange ;
     *  - envois : nombre de messages envoyés depuis sa dernière réponse (relances comprises) ;
     *  - relances : relances déjà faites (envois moins le premier message).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function lignes(): Collection
    {
        // Mémoïsé : appelé plusieurs fois par rendu du Brief (réponses dues, à
        // relancer, digest…). On garde le chargement COMPLET des fils d'e-mails.
        return $this->lignesCache ??= Contact::query()
            ->where(fn ($q) => $q->has('emails')->orHas('envoisManuels'))
            ->whereNull('suivi_pause_le') // « conversation terminée » : hors listes
            ->when($this->poleId, fn ($q) => $q->whereHas(
                'categorie',
                fn ($c) => $c->where('pole_id', $this->poleId),
            ))
            ->with([
                'emails' => fn ($q) => $q->orderByDesc('date_email')->orderByDesc('id'),
                'envoisManuels.encart',
            ])
            ->get()
            ->map(fn (Contact $c) => $this->ligne($c))
            ->sortBy(fn ($l) => $l['date'])
            ->values();
    }

    /** @return array<string, mixed> */
    private function ligne(Contact $c): array
    {
        $dernierMail = $c->emails->first();
        $dernierEnvoi = $c->envoisManuels->first();
        $dernierRecu = $c->emails->first(fn (Email $m) => $m->estEntrant());
        $depuis = $dernierRecu?->date_email;

        // Un envoi noté à la main après le dernier mail est l'échange le plus récent.
        $envoiPlusRecent = $dernierEnvoi && (! $dernierMail || $dernierMail->date_email === null
            || $dernierEnvoi->envoye_le->greaterThanOrEqualTo($dernierMail->date_email));

        $entrant = ! $envoiPlusRecent && $dernierMail?->estEntrant();

        $envois = $c->emails->filter(fn (Email $m) => ! $m->estEntrant() && ($depuis === null || $m->date_email?->greaterThan($depuis)))->count()
            + $c->envoisManuels->filter(fn ($e) => $depuis === null || $e->envoye_le->greaterThan($depuis))->count();

        return [
            'contact' => $c,
            'dernier' => $dernierMail,
            'entrant' => (bool) $entrant,
            'par_mail' => ! $envoiPlusRecent,
            'date' => $envoiPlusRecent ? $dernierEnvoi->envoye_le : $dernierMail?->date_email,
            'libelle' => $envoiPlusRecent ? $dernierEnvoi->resume() : ($dernierMail->objet ?: '(sans objet)'),
            'envois' => $entrant ? 0 : $envois,
            'relances' => $entrant ? 0 : max(0, $envois - 1),
        ];
    }
}
