<?php

namespace App\Services\Newsletter;

use App\Models\BoiteEmail;
use RuntimeException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Envoie UN mail de la newsletter depuis une boîte (SMTP, connexion chiffrée).
 * Seule exception à la règle « le CRM n'envoie jamais de mail » : la newsletter,
 * toujours lancée par Laurence.
 */
class EnvoiSmtp
{
    /** @param  array<string, string>  $entetes  En-têtes supplémentaires (désinscription en un clic…). */
    public function envoyer(BoiteEmail $boite, string $nomExpediteur, string $destinataire, string $objet, string $html, string $texte, array $entetes = []): void
    {
        if (blank($boite->email) || blank($boite->secret())) {
            throw new RuntimeException('Renseigne l’adresse et le mot de passe de la boîte « '.$boite->nomAffichage().' ».');
        }

        $dsn = sprintf('smtps://%s:%s@%s:465', rawurlencode($boite->email), rawurlencode((string) $boite->secret()), $boite->hoteSmtp());

        $mail = (new Email)
            ->from(new Address($boite->email, $nomExpediteur))
            ->to($destinataire)
            ->subject($objet)
            ->html($html)
            ->text($texte);
        foreach ($entetes as $nom => $valeur) {
            $mail->getHeaders()->addTextHeader($nom, $valeur);
        }

        try {
            (new Mailer(Transport::fromDsn($dsn)))->send($mail);
        } catch (Throwable $e) {
            $detail = $e->getMessage();
            throw new RuntimeException(match (true) {
                str_contains($detail, '535') || stripos($detail, 'authentication') !== false => 'La boîte refuse la connexion d’envoi : vérifie son mot de passe dans Réglages → Boîtes e-mail.',
                str_contains($detail, '550') || str_contains($detail, '554') || stripos($detail, 'limit') !== false => 'La boîte refuse l’envoi (limite d’envois atteinte ou adresse refusée). Détail : '.mb_substr($detail, 0, 200),
                default => 'Envoi impossible pour l’instant : '.mb_substr($detail, 0, 200),
            });
        }
    }
}
