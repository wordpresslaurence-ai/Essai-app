<?php

namespace App\Services\Email;

/**
 * Vérifie qu'un domaine d'adresse e-mail existe et peut recevoir des mails
 * (enregistrement MX, ou à défaut A). Réponse : true (existe), false (n'existe
 * pas), null (vérification impossible, par ex. pas de DNS sur l'hébergement).
 */
class VerificateurDomaine
{
    /** Grandes messageries : inutile de les vérifier. */
    private const CONNUS = [
        'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.fr', 'hotmail.be', 'outlook.com', 'outlook.fr', 'outlook.be',
        'live.com', 'live.fr', 'live.be', 'msn.com', 'yahoo.com', 'yahoo.fr', 'icloud.com', 'me.com', 'mac.com',
        'skynet.be', 'telenet.be', 'proximus.be', 'voo.be', 'scarlet.be', 'orange.fr', 'free.fr', 'sfr.fr', 'laposte.net',
        'wanadoo.fr', 'gmx.com', 'gmx.fr', 'protonmail.com', 'proton.me',
    ];

    /** @var array<string, bool> */
    private array $cache = [];

    private ?bool $dnsDisponible = null;

    public function existe(string $domaine): ?bool
    {
        $domaine = mb_strtolower(trim($domaine, " .\t\n"));
        if ($domaine === '' || ! str_contains($domaine, '.')) {
            return false;
        }
        if (in_array($domaine, self::CONNUS, true)) {
            return true;
        }

        // Si même un domaine connu ne répond pas, le DNS n'est pas utilisable ici : on ne conclut rien.
        $this->dnsDisponible ??= $this->resoudre('gmail.com');
        if (! $this->dnsDisponible) {
            return null;
        }

        return $this->cache[$domaine] ??= $this->resoudre($domaine);
    }

    /** Domaine d'une adresse, ou null si l'adresse n'en a pas. */
    public static function domaine(?string $adresse): ?string
    {
        $adresse = trim((string) $adresse);
        $position = strrpos($adresse, '@');

        return $position === false ? null : mb_strtolower(substr($adresse, $position + 1));
    }

    protected function resoudre(string $domaine): bool
    {
        $ascii = function_exists('idn_to_ascii') ? (idn_to_ascii($domaine) ?: $domaine) : $domaine;

        return @checkdnsrr($ascii.'.', 'MX') || @checkdnsrr($ascii.'.', 'A');
    }
}
