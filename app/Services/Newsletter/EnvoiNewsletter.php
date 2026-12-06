<?php

namespace App\Services\Newsletter;

use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\Inscription;
use App\Models\Newsletter;
use App\Models\NewsletterEnvoi;
use App\Models\Parametre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Envoi de la newsletter (étape C) : choix des destinataires, puis un mail à la
 * fois, dans la limite d'envois par jour (24 h glissantes), chacun avec son lien
 * de désinscription et l'en-tête de désinscription en un clic (Gmail, Outlook).
 */
class EnvoiNewsletter
{
    public const ENVOYE = 'envoye';

    public const QUOTA = 'quota';

    public const TERMINE = 'termine';

    public const ARRET = 'arret';

    public const ERREURS_A_LA_SUITE = 3;

    public function __construct(private EnvoiSmtp $smtp, private RenduNewsletter $rendu) {}

    /**
     * Destinataires possibles : abonnés et/ou participants (inscription confirmée
     * à une session), jamais les désinscrits, « Ne plus contacter », adresses
     * invalides ou fiches archivées ; une seule fois par adresse.
     *
     * @return Collection<int, Contact>
     */
    public function destinataires(bool $abonnes, bool $participants): Collection
    {
        if (! $abonnes && ! $participants) {
            return collect();
        }

        return Contact::query()
            ->actifs()
            ->whereNotNull('email')->where('email', '!=', '')
            ->whereNull('email_invalide_le')
            ->where(fn ($q) => $q->whereNull('ne_plus_contacter')->orWhere('ne_plus_contacter', false))
            ->whereNull('newsletter_desinscrit_le')
            ->where(function ($q) use ($abonnes, $participants) {
                if ($abonnes) {
                    $q->orWhereNotNull('newsletter_inscrit_le');
                }
                if ($participants) {
                    $q->orWhereHas('inscriptions', fn ($i) => $i->where('statut', Inscription::STATUT_CONFIRME));
                }
            })
            ->orderBy('id')
            ->get()
            ->unique(fn (Contact $c) => mb_strtolower(trim((string) $c->email)))
            ->values();
    }

    /** Prépare un envoi par destinataire et passe la newsletter « en cours d'envoi ». */
    public function preparer(Newsletter $n, bool $abonnes, bool $participants): int
    {
        $contacts = $this->destinataires($abonnes, $participants);

        foreach ($contacts as $c) {
            NewsletterEnvoi::firstOrCreate(
                ['newsletter_id' => $n->id, 'contact_id' => $c->id],
                ['email' => mb_strtolower(trim((string) $c->email)), 'statut' => NewsletterEnvoi::ATTENTE],
            );
        }

        $n->update(['statut' => Newsletter::EN_ENVOI]);

        return $contacts->count();
    }

    /** Envois encore possibles sur les 24 dernières heures. */
    public function quotaRestant(): int
    {
        $limite = (int) (Parametre::instance()->newsletter_limite_jour ?: 70);

        return max(0, $limite - NewsletterEnvoi::where('statut', NewsletterEnvoi::ENVOYE)
            ->where('envoye_le', '>', now()->subDay())->count());
    }

    /** Quand un envoi redevient possible (quota atteint) : 24 h après le plus ancien des dernières 24 h. */
    public function prochaineReprise(): ?Carbon
    {
        $plusAncien = NewsletterEnvoi::where('statut', NewsletterEnvoi::ENVOYE)
            ->where('envoye_le', '>', now()->subDay())->min('envoye_le');

        return $plusAncien ? Carbon::parse($plusAncien)->addDay()->addMinute() : null;
    }

    /** Envoie au destinataire suivant. Retourne ENVOYE, QUOTA, TERMINE ou ARRET (erreurs à la suite). */
    public function envoyerSuivant(Newsletter $n): string
    {
        if ($this->quotaRestant() <= 0) {
            return self::QUOTA;
        }

        $envoi = $n->envois()->where('statut', NewsletterEnvoi::ATTENTE)->with('contact')->orderBy('id')->first();
        if (! $envoi) {
            $n->update(['statut' => Newsletter::ENVOYEE]);

            return self::TERMINE;
        }

        $p = Parametre::instance();
        $contact = $envoi->contact;

        // Toujours destinataire ? (désinscription, adresse invalide… depuis la préparation)
        if (! $contact || $contact->newsletter_desinscrit_le !== null || $contact->ne_plus_contacter
            || $contact->email_invalide_le !== null || $contact->archived_at !== null || blank($contact->email)) {
            $envoi->update(['statut' => NewsletterEnvoi::ECARTE, 'erreur' => 'Plus destinataire (désinscrit(e), « Ne plus contacter » ou adresse invalide).']);

            return self::ENVOYE;
        }

        try {
            $boite = BoiteEmail::find($p->newsletter_boite_id)
                ?? throw new \RuntimeException('Choisis la boîte d’envoi dans les réglages de la newsletter.');
            $contact->lienDesinscription(); // crée le jeton personnel si besoin
            $lien = route('newsletter.desinscription', $contact->desinscription_jeton);

            $this->smtp->envoyer($boite, (string) ($p->newsletter_expediteur ?: 'Laurence'), (string) $contact->email, $n->objet,
                $this->rendu->html($n, $contact, $lien), $this->rendu->texte($n, $contact, $lien), [
                    'List-Unsubscribe' => '<'.$lien.'>',
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                ]);

            $envoi->update(['statut' => NewsletterEnvoi::ENVOYE, 'erreur' => null, 'envoye_le' => now()]);
        } catch (Throwable $e) {
            $envoi->update(['statut' => NewsletterEnvoi::ERREUR, 'erreur' => mb_substr($e->getMessage(), 0, 300)]);

            $dernieres = $n->envois()->whereIn('statut', [NewsletterEnvoi::ENVOYE, NewsletterEnvoi::ERREUR])
                ->orderByDesc('updated_at')->orderByDesc('id')->limit(self::ERREURS_A_LA_SUITE)->pluck('statut');
            if ($dernieres->count() === self::ERREURS_A_LA_SUITE && $dernieres->every(fn ($s) => $s === NewsletterEnvoi::ERREUR)) {
                return self::ARRET;
            }
        }

        return self::ENVOYE;
    }
}
