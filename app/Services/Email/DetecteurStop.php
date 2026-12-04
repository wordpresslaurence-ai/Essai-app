<?php

namespace App\Services\Email;

/**
 * Repère, dans une réponse reçue, une demande de ne plus être contacté :
 * « STOP », « désinscrivez-moi », « ne plus recevoir vos mails », « unsubscribe »…
 * Seul le texte de la personne compte (la citation du mail d'origine est écartée),
 * et rien n'est appliqué sans confirmation de Laurence.
 */
class DetecteurStop
{
    private const DEMANDES = [
        '/d[ée]sinscri(s|v|re|ption|t)/u',
        '/ne\s+(plus|pas)\s+(me\s+|nous\s+)?(contacter|recontacter|écrire|ecrire|relancer|solliciter)/u',
        '/ne\s+(souhaite|veux|désire|desire)\s+(plus|pas)\s+(être|etre)\s+(contacté|contacte|sollicité|sollicite|relancé|relance)/u',
        '/ne\s+(souhaite|veux|désire|desire)\s+plus\s+recevoir/u',
        '/(retirez|retire|supprimez|supprime|enlevez|enlève)[\s-]+(moi|nous|mon adresse|notre adresse)/u',
        '/\b(me|nous)\s+(retirer|supprimer|enlever|rayer)\s+(de|des)\s+(votre|vos|la|ta|tes)\s+(liste|fichier|contacts|envois|mailing)/u',
        '/d[ée]sabonn/u',
        '/\bunsubscribe\b|\bremove me\b|\bopt[\s-]?out\b/u',
        '/pas\s+intéress[ée]+s?\s*,?\s*merci\s+de\s+ne\s+plus/u',
    ];

    /** L'extrait qui exprime la demande, ou null s'il n'y en a pas. */
    public static function detecter(?string $objet, ?string $texte): ?string
    {
        $objet = trim((string) $objet);
        $propre = self::texteDeLaPersonne((string) $texte);

        // « STOP » seul en objet (éventuellement après « Re: ») ou seul sur une ligne.
        if (preg_match('/^(re|tr|fwd?)?\s*:?\s*stop\s*[.!]*$/iu', $objet)) {
            return 'Objet : '.$objet;
        }
        foreach (preg_split('/\R/u', $propre) ?: [] as $ligne) {
            if (preg_match('/^\s*stop\s*[.!]*\s*$/iu', $ligne)) {
                return 'STOP';
            }
        }

        $minuscules = mb_strtolower($propre);
        foreach (self::DEMANDES as $motif) {
            if (preg_match($motif, $minuscules, $m, PREG_OFFSET_CAPTURE)) {
                $debut = max(0, $m[0][1] - 60);

                return trim(preg_replace('/\s+/u', ' ', (string) substr($propre, $debut, 200)) ?? '');
            }
        }

        return null;
    }

    /** Le texte écrit par la personne, sans la citation du mail auquel elle répond. */
    public static function texteDeLaPersonne(string $texte): string
    {
        $lignes = [];
        foreach (preg_split('/\R/u', $texte) ?: [] as $ligne) {
            $l = trim($ligne);
            if (preg_match('/^(le .{5,120}a écrit\s*:|on .{5,120}wrote\s*:|-{2,}\s*(original|message d.origine|message transféré)|de\s*:\s*.+@|from\s*:\s*.+@|envoyé\s*:|sent\s*:)/iu', $l)) {
                break; // début de la citation
            }
            // Lignes citées, et notre propre pied « Se désinscrire » repris dans la réponse.
            if (str_starts_with($l, '>') || preg_match('#/desinscription/|se désinscrire|ne souhaitez plus recevoir mes messages#iu', $l)) {
                continue;
            }
            $lignes[] = $ligne;
        }

        // Au plus 1 500 caractères : la réponse elle-même, pas un long fil.
        return mb_substr(implode("\n", $lignes), 0, 1500);
    }
}
