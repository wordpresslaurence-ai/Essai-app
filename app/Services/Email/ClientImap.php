<?php

namespace App\Services\Email;

use App\Models\BoiteEmail;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Lecture d'une boîte e-mail via IMAP (extension PHP native « imap »), en lecture
 * seule. Le serveur, le port et les dossiers viennent de la boîte (Gmail, Hostinger
 * ou autre) ; les identifiants sont chiffrés. Le vrai échange réseau n'est exercé
 * qu'au jalon de test réel ; en test automatique on utilise LecteurFactice.
 */
class ClientImap implements LecteurEmails
{
    public function tester(BoiteEmail $boite): bool
    {
        $this->verifierExtension();
        $this->verifierIdentifiants($boite);

        $flux = @imap_open($boite->chaineImap('INBOX'), $boite->email, (string) $boite->secret(), OP_READONLY, 1);

        if ($flux === false) {
            throw new RuntimeException($this->dernierMessageErreur());
        }

        imap_close($flux);
        self::viderErreurs();

        return true;
    }

    public function recupererDepuis(BoiteEmail $boite, ?CarbonInterface $depuis): array
    {
        $this->verifierExtension();
        $this->verifierIdentifiants($boite);

        // Borne : la date fournie, sinon 90 jours en arrière.
        $borne = $depuis ?? Carbon::now()->subDays(90);
        $critere = 'SINCE "'.$borne->copy()->subDay()->format('d M Y').'"';

        $messages = [];

        foreach ($this->dossiersLus($boite) as $dossier) {
            $flux = @imap_open($boite->chaineImap($dossier), $boite->email, (string) $boite->secret(), OP_READONLY, 1);
            if ($flux === false) {
                continue; // un dossier absent ne doit pas tout bloquer
            }

            $ids = imap_search($flux, $critere, SE_UID) ?: [];
            foreach ($ids as $uid) {
                $entete = imap_rfc822_parse_headers(imap_fetchheader($flux, $uid, FT_UID));
                $message = $this->construireMessage($flux, $uid, $entete, strtoupper($dossier) !== 'INBOX');
                if ($message !== null) {
                    $messages[] = $message;
                }
            }

            imap_close($flux);
        }

        // Vide les erreurs IMAP des dossiers absents (ex. « Sent » chez Hostinger, où
        // tout est sous « INBOX. ») : sinon PHP les signale en fin de requête.
        self::viderErreurs();

        return $messages;
    }

    /**
     * Dossiers lus : réception, et tous les dossiers d'envoi trouvés sur le serveur
     * (« Sent », « Envoyés », « Messages envoyés »…), en plus des noms habituels.
     * Un dossier d'envoi au nom inattendu n'est ainsi plus oublié.
     *
     * @return list<string>
     */
    private function dossiersLus(BoiteEmail $boite): array
    {
        $dossiers = $boite->dossiers();

        // Même avec un dossier « Envoyés » saisi à la main, on ajoute ceux trouvés sur
        // le serveur : un nom mal saisi ne doit pas faire manquer les mails envoyés.
        foreach ($this->dossiersServeur($boite) as $lisible) {
            if (self::estDossierEnvoi($lisible)) {
                $dossiers[] = $lisible;
            }
        }

        return array_values(array_unique($dossiers));
    }

    /** Un nom de dossier qui évoque les mails envoyés (et pas les brouillons ni la corbeille). */
    public static function estDossierEnvoi(string $nom): bool
    {
        return preg_match('/sent|envoy|gesendet|enviad|inviat|verzonden/i', $nom) === 1
            && preg_match('/draft|brouillon|trash|corbeille|spam|junk|ind[ée]sirable/i', $nom) !== 1;
    }

    /**
     * Tous les dossiers de la boîte sur le serveur, en clair (UTF-8).
     *
     * @return list<string>
     */
    private function dossiersServeur(BoiteEmail $boite): array
    {
        $racine = '{'.$boite->hoteImap().':'.$boite->portImap().'/imap/ssl/novalidate-cert}';
        $noms = [];

        // Connexion à la racine (sans dossier) pour lister ; à défaut, via la réception.
        foreach ([[$racine, OP_HALFOPEN], [$racine.'INBOX', OP_READONLY]] as [$adresse, $options]) {
            $flux = @imap_open($adresse, $boite->email, (string) $boite->secret(), $options, 1);
            if ($flux === false) {
                continue;
            }

            $liste = @imap_list($flux, $racine, '*') ?: [];
            @imap_close($flux);

            foreach ($liste as $nom) {
                $nom = substr($nom, strlen($racine));
                $noms[] = function_exists('mb_convert_encoding') ? (@mb_convert_encoding($nom, 'UTF-8', 'UTF7-IMAP') ?: $nom) : $nom;
            }

            if ($noms !== []) {
                break;
            }
        }
        self::viderErreurs();

        return array_values(array_unique($noms));
    }

    public function derniersEnvoyes(BoiteEmail $boite, int $nombre = 8): array
    {
        $this->verifierExtension();
        $this->verifierIdentifiants($boite);
        $resultat = [];

        foreach ($this->dossiersLus($boite) as $dossier) {
            if (strtoupper($dossier) === 'INBOX') {
                continue;
            }
            $flux = @imap_open($boite->chaineImap($dossier), $boite->email, (string) $boite->secret(), OP_READONLY, 1);
            if ($flux === false) {
                continue;
            }

            $uids = imap_search($flux, 'ALL', SE_UID) ?: [];
            foreach (array_slice(array_reverse($uids), 0, $nombre) as $uid) {
                $entete = imap_rfc822_parse_headers(imap_fetchheader($flux, $uid, FT_UID));
                $de = $this->premiereAdresse($entete->from ?? []);
                if ($de === null) {
                    continue;
                }
                $messageId = isset($entete->message_id) ? trim($entete->message_id) : '';
                if ($messageId === '') {
                    $messageId = '<sans-id-'.sha1(mb_strtolower($de).'|'.implode(',', $this->toutesAdresses($entete->to ?? []))
                        .'|'.($entete->date ?? '').'|'.($entete->subject ?? '')).'@crm>';
                }
                $resultat[] = ['dossier' => $dossier, 'message' => new MessageEmail(
                    messageId: $messageId,
                    expediteur: $de,
                    destinataires: $this->toutesAdresses($entete->to ?? []),
                    objet: isset($entete->subject) ? $this->decoder($entete->subject) : null,
                    texte: null,
                    date: $this->parserDate($entete->date ?? null),
                    envoye: true,
                )];
            }
            imap_close($flux);
        }
        self::viderErreurs();

        usort($resultat, fn ($a, $b) => $b['message']->date <=> $a['message']->date);

        return array_slice($resultat, 0, $nombre);
    }

    public function diagnostic(BoiteEmail $boite): array
    {
        $this->verifierExtension();
        $this->verifierIdentifiants($boite);

        $critere = 'SINCE "'.now()->subDays(31)->format('d M Y').'"';
        $lignes = [];
        $lus = $this->dossiersLus($boite);

        // Les dossiers lus, puis tous les autres dossiers du serveur (pour repérer où
        // sont rangés les mails envoyés si ce n'est pas dans un dossier attendu).
        foreach (array_values(array_unique([...$lus, ...$this->dossiersServeur($boite)])) as $dossier) {
            $flux = @imap_open($boite->chaineImap($dossier), $boite->email, (string) $boite->secret(), OP_READONLY, 1);
            $lignes[] = [
                'dossier' => $dossier,
                'envoi' => strtoupper($dossier) !== 'INBOX',
                'lu' => in_array($dossier, $lus, true),
                'ouvert' => $flux !== false,
                'messages_30j' => $flux !== false ? count(imap_search($flux, $critere, SE_UID) ?: []) : 0,
            ];
            if ($flux !== false) {
                imap_close($flux);
            }
        }
        self::viderErreurs();

        return $lignes;
    }

    private function construireMessage(\IMAP\Connection|false $flux, int $uid, object $entete, bool $envoye = false): ?MessageEmail
    {
        $de = $this->premiereAdresse($entete->from ?? []);
        if ($de === null) {
            return null;
        }

        // Sans identifiant (certains brouillons envoyés depuis un webmail), on en
        // fabrique un stable à partir de l'expéditeur, des destinataires, de la date
        // et de l'objet : le mail est importé, et une seule fois.
        $messageId = isset($entete->message_id) ? trim($entete->message_id) : '';
        if ($messageId === '') {
            $messageId = '<sans-id-'.sha1(mb_strtolower($de).'|'.implode(',', $this->toutesAdresses($entete->to ?? []))
                .'|'.($entete->date ?? '').'|'.($entete->subject ?? '')).'@crm>';
        }

        $corps = $this->extraireCorps($flux, $uid);

        return new MessageEmail(
            messageId: $messageId,
            expediteur: $de,
            destinataires: $this->toutesAdresses($entete->to ?? []),
            objet: isset($entete->subject) ? $this->decoder($entete->subject) : null,
            texte: $corps,
            date: $this->parserDate($entete->date ?? null),
            filId: $this->racineDuFil($entete, $messageId),
            envoye: $envoye,
        );
    }

    /**
     * Date de l'en-tête, TOUJOURS normalisée en UTC. Les mails peuvent arriver
     * avec des fuseaux différents (reçu en +01:00, envoyé en UTC…) ; comme la
     * colonne datetime ne garde pas le décalage, on doit tout ramener au même
     * fuseau pour que l'ordre chronologique (et donc « réponse due » / « à
     * relancer ») soit correct.
     */
    private function parserDate(?string $date): Carbon
    {
        if ($date === null || trim($date) === '') {
            return Carbon::now('UTC');
        }

        try {
            return Carbon::parse($date)->setTimezone('UTC');
        } catch (\Throwable) {
            return Carbon::now('UTC');
        }
    }

    /**
     * Identifiant de fil (court et stable) : la RACINE de la conversation,
     * c.-à-d. le 1er message-id des References (sinon In-Reply-To, sinon le
     * message lui-même). On évite de stocker toute la chaîne (colonne limitée).
     */
    private function racineDuFil(object $entete, string $messageId): string
    {
        foreach (['references', 'in_reply_to'] as $champ) {
            if (isset($entete->{$champ}) && preg_match('/<[^>]+>/', (string) $entete->{$champ}, $m)) {
                return mb_substr($m[0], 0, 255);
            }
        }

        return mb_substr($messageId, 0, 255);
    }

    /** @param array<object> $adresses */
    private function premiereAdresse(array $adresses): ?string
    {
        foreach ($adresses as $a) {
            if (isset($a->mailbox, $a->host)) {
                return strtolower($a->mailbox.'@'.$a->host);
            }
        }

        return null;
    }

    /**
     * @param  array<object>  $adresses
     * @return list<string>
     */
    private function toutesAdresses(array $adresses): array
    {
        $out = [];
        foreach ($adresses as $a) {
            if (isset($a->mailbox, $a->host)) {
                $out[] = strtolower($a->mailbox.'@'.$a->host);
            }
        }

        return $out;
    }

    /**
     * Décode un en-tête MIME (objet) en texte UTF-8. Chaque morceau est converti
     * depuis sa charset déclarée (ISO-8859-1, Windows-1252…) : sans cela, un « é »
     * arrive en octet brut et MySQL (utf8mb4) refuse l'insertion.
     */
    private function decoder(string $valeur): string
    {
        $texte = '';

        foreach (imap_mime_header_decode($valeur) as $p) {
            $texte .= $this->versUtf8($p->text, $p->charset ?? 'default');
        }

        return $this->versUtf8($texte); // filet de sécurité
    }

    /**
     * Extrait le corps texte d'un message en UTF-8 propre : on repère la partie
     * text/plain, on défait l'encodage de transfert (base64 / quoted-printable)
     * puis on convertit depuis la charset du message. Tout est gardé défensif :
     * en cas de doute on renvoie la première section, jamais d'exception.
     */
    private function extraireCorps(\IMAP\Connection|false $flux, int $uid): ?string
    {
        $structure = @imap_fetchstructure($flux, $uid, FT_UID);

        if ($structure === false) {
            $brut = (string) @imap_fetchbody($flux, $uid, '1', FT_UID | FT_PEEK);
            $corps = trim($this->versUtf8($brut));

            return $corps !== '' ? $corps : null;
        }

        [$section, $encoding, $charset] = $this->sectionTexte($structure);

        $brut = (string) @imap_fetchbody($flux, $uid, $section, FT_UID | FT_PEEK);

        $decode = match ($encoding) {
            3 => (string) base64_decode($brut, false),   // BASE64
            4 => quoted_printable_decode($brut),          // QUOTED-PRINTABLE
            default => $brut,
        };

        $corps = trim($this->versUtf8($decode, $charset));

        return $corps !== '' ? $corps : null;
    }

    /**
     * Localise la section text/plain (sinon la 1ʳᵉ) et renvoie
     * [numéro de section, encodage de transfert, charset].
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private function sectionTexte(object $structure): array
    {
        // Message simple (non multipart) : une seule section « 1 ».
        if (empty($structure->parts)) {
            return ['1', (int) ($structure->encoding ?? 0), $this->charsetDe($structure)];
        }

        $repli = null;

        foreach ($structure->parts as $i => $part) {
            $num = (string) ($i + 1);

            // Partie imbriquée (multipart/alternative) : on descend d'un niveau.
            if (! empty($part->parts)) {
                foreach ($part->parts as $j => $sous) {
                    if ($this->estTextePlain($sous)) {
                        return [$num.'.'.($j + 1), (int) ($sous->encoding ?? 0), $this->charsetDe($sous)];
                    }
                }

                continue;
            }

            if ($this->estTextePlain($part)) {
                return [$num, (int) ($part->encoding ?? 0), $this->charsetDe($part)];
            }

            $repli ??= [$num, (int) ($part->encoding ?? 0), $this->charsetDe($part)];
        }

        return $repli ?? ['1', (int) ($structure->encoding ?? 0), $this->charsetDe($structure)];
    }

    /** Vrai si la partie est du text/plain (type 0 = text, sous-type PLAIN). */
    private function estTextePlain(object $part): bool
    {
        return (int) ($part->type ?? 0) === 0
            && strtoupper((string) ($part->subtype ?? '')) === 'PLAIN';
    }

    /** Charset déclarée d'une partie MIME (défaut : UTF-8). */
    private function charsetDe(object $part): string
    {
        foreach (($part->parameters ?? []) as $p) {
            if (strtoupper((string) ($p->attribute ?? '')) === 'CHARSET') {
                return (string) $p->value;
            }
        }

        return 'UTF-8';
    }

    /**
     * Convertit une chaîne en UTF-8 valide. Si la charset est connue on l'utilise ;
     * sinon, pour des octets non-UTF-8 (souvent latin-1 / Windows-1252), on replie
     * sur Windows-1252 — surensemble de l'ISO-8859-1 couvrant les mails courants.
     */
    private function versUtf8(string $valeur, string $charset = 'default'): string
    {
        if ($valeur === '') {
            return '';
        }

        $charset = strtoupper($charset);

        if ($charset !== 'DEFAULT' && $charset !== 'UTF-8' && $charset !== 'US-ASCII' && function_exists('mb_convert_encoding')) {
            $converti = @mb_convert_encoding($valeur, 'UTF-8', $charset);
            if (is_string($converti) && $converti !== '') {
                return $converti;
            }
        }

        if (function_exists('mb_check_encoding') && mb_check_encoding($valeur, 'UTF-8')) {
            return $valeur;
        }

        $converti = function_exists('mb_convert_encoding')
            ? @mb_convert_encoding($valeur, 'UTF-8', 'Windows-1252')
            : null;

        return is_string($converti) && $converti !== '' ? $converti : $valeur;
    }

    private function verifierExtension(): void
    {
        if (! function_exists('imap_open')) {
            throw new RuntimeException("L'extension IMAP de PHP n'est pas disponible sur l'hébergement.");
        }
    }

    private function verifierIdentifiants(BoiteEmail $boite): void
    {
        if (blank($boite->email) || blank($boite->secret())) {
            throw new RuntimeException("Renseigne d'abord l'adresse et le mot de passe de la boîte « ".$boite->nomAffichage().' ».');
        }
    }

    private function dernierMessageErreur(): string
    {
        $erreurs = imap_errors() ?: [];

        return self::interpreterErreur((string) (end($erreurs) ?: ''));
    }

    /**
     * Traduit une erreur IMAP brute en message clair : identifiants refusés
     * (mauvais fournisseur / mot de passe non retapé) vs serveur injoignable
     * (hôte, port, réseau, certificat). Statique et pure pour être testable
     * sans l'extension IMAP.
     */
    public static function interpreterErreur(string $dernier): string
    {
        if ($dernier === '') {
            return 'Connexion impossible : vérifie le fournisseur, l’adresse et le mot de passe.';
        }

        $bas = strtolower($dernier);

        // Le mot de passe (ou l'adresse) est refusé par le serveur : souvent un
        // mot de passe non retapé, ou le mauvais fournisseur (donc le mauvais
        // serveur) pour cette adresse.
        if (str_contains($bas, 'authenticationfailed')
            || str_contains($bas, 'invalid credentials')
            || str_contains($bas, 'authentication failed')
            || str_contains($bas, 'login failure')
            || str_contains($bas, 'authentication')) {
            return 'Identifiants refusés par le serveur. Vérifie que le fournisseur est le bon '
                .'(Gmail vs Hostinger), puis retape le mot de passe de la boîte. Détail : '.$dernier;
        }

        // On n'a pas pu joindre le serveur (hôte/port/réseau/certificat).
        if (str_contains($bas, 'can not connect')
            || str_contains($bas, 'cannot connect')
            || str_contains($bas, 'connection refused')
            || str_contains($bas, 'timed out')
            || str_contains($bas, 'host not found')
            || str_contains($bas, 'no route')
            || str_contains($bas, 'name or service not known')
            || str_contains($bas, 'certificate')
            || str_contains($bas, 'ssl')) {
            return 'Serveur injoignable : vérifie le fournisseur et, en mode « Autre », '
                .'le serveur IMAP et le port. Détail : '.$dernier;
        }

        return 'Connexion refusée : '.$dernier;
    }

    /** Vide les piles d'erreurs et d'alertes IMAP (elles seraient sinon signalées en fin de requête). */
    private static function viderErreurs(): void
    {
        if (function_exists('imap_errors')) {
            imap_errors();
            imap_alerts();
        }
    }
}
