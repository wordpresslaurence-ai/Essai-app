<?php

namespace App\Services\Telegram;

use App\Models\Parametre;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Appels à l'API des robots Telegram (api.telegram.org). Le jeton du robot est
 * lu dans les réglages (chiffré) ; il n'apparaît jamais dans les messages d'erreur.
 */
class ClientTelegram
{
    /** Version du branchement : à augmenter quand la liste des événements reçus change. */
    public const VERSION_BRANCHEMENT = 3;

    public function __construct(private ?string $jeton = null) {}

    private function jeton(): string
    {
        $jeton = $this->jeton ?? Parametre::instance()->secret('telegram_jeton');

        if (blank($jeton)) {
            throw new RuntimeException('Le robot Telegram n’est pas encore connecté (Réglages → Telegram).');
        }

        return $jeton;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>|bool Le champ « result » de la réponse.
     */
    private function appeler(string $methode, array $donnees = [], ?array $fichier = null): array|bool
    {
        try {
            $url = 'https://api.telegram.org/bot'.$this->jeton().'/'.$methode;

            if ($fichier !== null) {
                // Envoi d'un fichier : formulaire multipart, les tableaux en JSON.
                $champs = array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v, $donnees);
                $reponse = Http::timeout(30)->connectTimeout(5)
                    ->attach($fichier['champ'], $fichier['contenu'], $fichier['nom'])
                    ->post($url, $champs);
            } else {
                $reponse = Http::timeout(10)->connectTimeout(5)->asJson()->post($url, $donnees);
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new RuntimeException('Telegram ne répond pas pour l’instant. Réessaie dans un moment.');
        }

        if (! $reponse->json('ok')) {
            $detail = (string) $reponse->json('description', 'erreur '.$reponse->status());

            throw new RuntimeException(match (true) {
                $reponse->status() === 401 || $reponse->status() === 404 => 'Telegram refuse ce jeton : vérifie que tu as copié le jeton complet donné par BotFather.',
                str_contains($detail, 'not enough rights') || str_contains($detail, 'CHAT_ADMIN_REQUIRED') || str_contains($detail, 'chat not found')
                    => 'Le robot n’a pas les droits nécessaires dans ce canal : vérifie qu’il y est administrateur, avec « Inviter via un lien », « Bannir des utilisateurs » et « Modifier les messages des autres ». (Détail : '.$detail.')',
                str_contains($detail, "message can't be edited") || str_contains($detail, 'MESSAGE_AUTHOR_REQUIRED')
                    => 'Telegram ne permet pas au robot de modifier cette publication. (Détail : '.$detail.')',
                str_contains($detail, 'bot was blocked') => 'Cette personne a bloqué le robot : le message ne peut pas lui parvenir.',
                default => 'Telegram a refusé la demande : '.$detail,
            });
        }

        return $reponse->json('result');
    }

    /** @return array<string, mixed> Identité du robot (username, first_name…). */
    public function moi(): array
    {
        return (array) $this->appeler('getMe');
    }

    public function brancher(string $url, string $secret): void
    {
        $this->appeler('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'channel_post', 'my_chat_member', 'chat_member', 'callback_query', 'edited_channel_post'],
        ]);
    }

    public function debrancher(): void
    {
        $this->appeler('deleteWebhook');
    }

    /** @return array<string, mixed> État du branchement (adresse, dernière erreur, messages en attente). */
    public function etat(): array
    {
        return (array) $this->appeler('getWebhookInfo');
    }

    public function modifierTexte(string $chatId, string $messageId, string $texte): void
    {
        $this->appeler('editMessageText', ['chat_id' => $chatId, 'message_id' => (int) $messageId, 'text' => mb_substr($texte, 0, 4000)]);
    }

    public function epingler(string $chatId, string $messageId): void
    {
        $this->appeler('pinChatMessage', ['chat_id' => $chatId, 'message_id' => (int) $messageId, 'disable_notification' => true]);
    }

    /** Ajoute le bouton « ✓ Fait » sous une publication du canal. */
    public function ajouterBoutonFait(string $chatId, string $messageId, int $pratiqueId): void
    {
        $this->appeler('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => (int) $messageId,
            'reply_markup' => ['inline_keyboard' => [[['text' => '✓ Fait', 'callback_data' => 'fait:'.$pratiqueId]]]],
        ]);
    }

    /** Petite réponse affichée à la personne qui a cliqué sur un bouton. */
    public function repondreBouton(string $callbackId, string $texte): void
    {
        $this->appeler('answerCallbackQuery', ['callback_query_id' => $callbackId, 'text' => $texte]);
    }

    /** Lien d'invitation personnel : une seule entrée, expiration facultative (horodatage). */
    public function creerLienInvitation(string $chatId, string $nom, ?int $expire = null): string
    {
        $donnees = ['chat_id' => $chatId, 'name' => mb_substr($nom, 0, 32), 'member_limit' => 1];
        if ($expire) {
            $donnees['expire_date'] = $expire;
        }

        $resultat = $this->appeler('createChatInviteLink', $donnees);

        if (! is_array($resultat) || blank($resultat['invite_link'] ?? null)) {
            throw new RuntimeException('Telegram n’a pas renvoyé de lien d’invitation.');
        }

        return (string) $resultat['invite_link'];
    }

    public function revoquerLien(string $chatId, string $lien): void
    {
        $this->appeler('revokeChatInviteLink', ['chat_id' => $chatId, 'invite_link' => $lien]);
    }

    /** Retire quelqu'un du canal, sans l'empêcher d'y revenir plus tard avec un nouveau lien. */
    public function exclure(string $chatId, string $userId): void
    {
        $this->appeler('banChatMember', ['chat_id' => $chatId, 'user_id' => (int) $userId]);
        $this->appeler('unbanChatMember', ['chat_id' => $chatId, 'user_id' => (int) $userId, 'only_if_banned' => true]);
    }

    /** Envoie un message texte ; retourne son identifiant Telegram. */
    /** @param  array<string, mixed>|null  $clavier  Boutons sous la zone de saisie (ex. partage du numéro). */
    public function envoyer(string $chatId, string $texte, ?array $clavier = null): ?string
    {
        $donnees = ['chat_id' => $chatId, 'text' => mb_substr($texte, 0, 4000)];
        if ($clavier !== null) {
            $donnees['reply_markup'] = $clavier;
        }

        $resultat = $this->appeler('sendMessage', $donnees);

        return is_array($resultat) && isset($resultat['message_id']) ? (string) $resultat['message_id'] : null;
    }

    /**
     * Envoie une photo (contenu binaire), avec sa légende et ses boutons.
     *
     * @param  array<string, mixed>|null  $clavier
     */
    public function envoyerPhoto(string $chatId, string $contenu, string $nomFichier, ?string $legende = null, ?array $clavier = null): ?string
    {
        $donnees = ['chat_id' => $chatId];
        if (filled($legende)) {
            $donnees['caption'] = mb_substr((string) $legende, 0, 1024);
        }
        if ($clavier !== null) {
            $donnees['reply_markup'] = $clavier;
        }

        $resultat = $this->appeler('sendPhoto', $donnees, ['champ' => 'photo', 'contenu' => $contenu, 'nom' => $nomFichier]);

        return is_array($resultat) && isset($resultat['message_id']) ? (string) $resultat['message_id'] : null;
    }
}
