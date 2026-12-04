<?php

namespace App\Services\Email;

/**
 * Reconnaît un avis de non-remise (« Undelivered Mail », « Mail delivery failed »,
 * « 550 … NXDOMAIN »…) et en extrait les adresses refusées et la raison.
 * Seuls les échecs DÉFINITIFS comptent : un simple retard (« delayed ») est ignoré.
 */
class AvisNonRemise
{
    public static function estUnAvis(MessageEmail $message): bool
    {
        $de = mb_strtolower($message->expediteur);
        $objet = mb_strtolower((string) $message->objet);

        return (bool) preg_match('/^(mailer-daemon|postmaster|mail-daemon)@/', $de)
            || (bool) preg_match('/undeliver|undelivered|delivery status notification|mail delivery (failed|failure)|returned mail|delivery failure|non remis|non distribuable|échec de (la )?(remise|distribution)|impossible de remettre/u', $objet);
    }

    /** Échec définitif (et non un retard, avec nouvel essai prévu). */
    public static function estDefinitif(MessageEmail $message): bool
    {
        $texte = mb_strtolower($message->objet.' '.$message->texte);

        if (preg_match('/\(delay\)|delayed|will (retry|continue to try)|has not yet been delivered|retard|nouvel essai/u', $texte)
            && ! preg_match('/\b5\.\d\.\d+\b|\b55\d\b|nxdomain|giving up|permanent/u', $texte)) {
            return false;
        }

        return (bool) preg_match('/\b5\d\d\b|\b5\.\d\.\d+\b|nxdomain|giving up|permanent|user unknown|unknown user|does not exist|doesn\'t exist|no such (user|domain|recipient)|address not found|recipient address rejected|mailbox (unavailable|not found)|n\'existe pas|introuvable|adresse inconnue/u', $texte);
    }

    /**
     * Adresses refusées citées dans l'avis (hors adresses à ignorer, ex. la boîte).
     *
     * @param  list<string>  $ignorer
     * @return list<string>
     */
    public static function adresses(MessageEmail $message, array $ignorer = []): array
    {
        $texte = (string) $message->texte;
        $trouvees = [];

        $motifs = [
            '/(?:final|original)-recipient:\s*rfc822;\s*<?([^\s<>;]+@[^\s<>;]+)>?/i',
            '/addressed to\s*<?([^\s<>]+@[^\s<>]+)/i',
            '/^\s*<([^\s<>]+@[^\s<>]+)>\s*:/m',
            '/(?:to|à|destinataire)\s*:?\s*<([^\s<>]+@[^\s<>]+)>/iu',
        ];
        foreach ($motifs as $motif) {
            if (preg_match_all($motif, $texte, $m)) {
                array_push($trouvees, ...$m[1]);
            }
        }

        $ignorer = array_map('mb_strtolower', $ignorer);

        return array_values(array_unique(array_filter(
            array_map(fn ($a) => mb_strtolower(trim($a, " .,;:<>\"'")), $trouvees),
            fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL) && ! in_array($a, $ignorer, true)
                && ! preg_match('/^(mailer-daemon|postmaster)@/', $a),
        )));
    }

    /** Raison lisible : la ligne qui contient le code d'erreur, raccourcie. */
    public static function raison(MessageEmail $message): string
    {
        foreach (preg_split('/\R/', (string) $message->texte) ?: [] as $ligne) {
            $ligne = trim($ligne);
            if ($ligne !== '' && preg_match('/\b5\d\d\b|\b5\.\d\.\d+\b|nxdomain|user unknown|does not exist|address not found|rejected|n\'existe pas/i', $ligne)) {
                return 'Mail non remis : '.mb_substr($ligne, 0, 180);
            }
        }

        return 'Mail non remis'.(filled($message->objet) ? ' : '.mb_substr((string) $message->objet, 0, 150) : '');
    }
}
