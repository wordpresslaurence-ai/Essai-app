<?php

namespace App\Http\Controllers;

use App\Models\CanalTelegram;
use App\Models\Contact;
use App\Models\Encart;
use App\Models\Inscription;
use App\Models\Contenu;
use App\Models\MessageTelegram;
use App\Models\PratiqueFaite;
use App\Models\PratiqueTelegram;
use App\Models\Parametre;
use App\Services\Telegram\ClientTelegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reçoit les messages envoyés au robot Telegram. Appel de serveur à serveur :
 * Telegram joint à chaque appel le secret convenu au branchement.
 */
class WebhookTelegramController extends Controller
{
    public function __invoke(Request $request, ClientTelegram $telegram): JsonResponse
    {
        $attendu = (string) Parametre::instance()->telegram_secret;
        $recu = (string) $request->header('X-Telegram-Bot-Api-Secret-Token');

        abort_unless($attendu !== '' && hash_equals($attendu, $recu), 404);

        // Le robot voit une publication dans un canal où il est administrateur : on mémorise le canal.
        // (Une publication modifiée compte aussi : on peut ajouter #pratique après coup.)
        if (is_array($post = $request->input('channel_post') ?? $request->input('edited_channel_post'))) {
            $canal = $this->memoriserCanal((array) data_get($post, 'chat'), true);

            // Publication marquée #pratique : bouton « ✓ Fait » et lien avec le calendrier de contenu.
            $texte = (string) (data_get($post, 'text') ?? data_get($post, 'caption') ?? '');
            if ($canal && PratiqueTelegram::estPratique($texte)) {
                $this->enregistrerPratique($telegram, $canal, $post, $texte);
            }

            return response()->json(['ok' => true]);
        }

        // Clic sur « ✓ Fait » sous une pratique.
        if (is_array($clic = $request->input('callback_query'))) {
            $this->noterPratiqueFaite($telegram, $clic);

            return response()->json(['ok' => true]);
        }

        // Le robot est ajouté à un canal (ou en est retiré).
        if (is_array($changement = $request->input('my_chat_member'))) {
            $statut = (string) data_get($changement, 'new_chat_member.status');
            $this->memoriserCanal((array) data_get($changement, 'chat'), $statut === 'administrator');

            return response()->json(['ok' => true]);
        }

        // Quelqu'un rejoint un canal avec son lien personnel : on note son compte sur l'inscription.
        if (is_array($membre = $request->input('chat_member'))) {
            $lien = (string) data_get($membre, 'invite_link.invite_link');
            $statut = (string) data_get($membre, 'new_chat_member.status');

            if ($lien !== '' && in_array($statut, ['member', 'restricted'], true)) {
                $inscription = Inscription::where('acces_lien', $lien)->first();
                $inscription?->update([
                    'acces_telegram_id' => (string) data_get($membre, 'new_chat_member.user.id'),
                    'acces_rejoint_le' => $inscription->acces_rejoint_le ?? now(),
                ]);
            }

            return response()->json(['ok' => true]);
        }

        $message = $request->input('message');

        // Seules les conversations privées avec le robot nous intéressent.
        if (! is_array($message) || data_get($message, 'chat.type') !== 'private') {
            return response()->json(['ok' => true]);
        }

        $chatId = (string) data_get($message, 'chat.id');
        $texte = (string) (data_get($message, 'text') ?? data_get($message, 'caption') ?? '');
        $expediteur = trim(data_get($message, 'from.first_name', '').' '.data_get($message, 'from.last_name', ''))
            ?: (string) data_get($message, 'from.username', '');

        $userId = (string) data_get($message, 'from.id');
        $contact = Contact::where('telegram_id', $chatId)->first();

        // « /start <jeton> » : la personne ouvre son lien personnel, on relie son compte à sa fiche.
        if (preg_match('/^\/start(?:\s+(\S+))?/', $texte, $m)) {
            // Lien d'entrée d'un encart (pub, bio, QR code) : on envoie l'encart et on crée la fiche.
            if (isset($m[1]) && str_starts_with($m[1], Encart::PREFIXE_TELEGRAM)) {
                $encart = Encart::actifs()->where('code', substr($m[1], strlen(Encart::PREFIXE_TELEGRAM)))->first();
                if ($encart) {
                    $this->accueillirParEncart($telegram, $encart, $message, $contact ?? $this->contactParCanal($userId), $chatId, $expediteur);

                    return response()->json(['ok' => true]);
                }
            }

            $parLien = isset($m[1]) ? Contact::where('telegram_jeton_lien', $m[1])->first() : null;
            $reconnu = $parLien ?? $contact ?? $this->contactParCanal($userId);

            if ($reconnu && ! $contact?->is($reconnu)) {
                $this->relier($reconnu, $chatId, $expediteur);
            }

            if ($reconnu) {
                $this->repondre($telegram, $chatId, 'Bonjour '.($reconnu->prenom ?: $reconnu->nomComplet())
                    .', c’est bien noté. Vous pouvez m’écrire ici vos questions, je vous répondrai personnellement. Laurence');
            } else {
                $this->demanderNumero($telegram, $chatId, 'Bonjour.');
            }

            return response()->json(['ok' => true]);
        }

        // Numéro partagé avec le bouton « Partager mon numéro » (le sien uniquement).
        if (! $contact && is_array($partage = data_get($message, 'contact'))
            && (string) data_get($partage, 'user_id') === $userId) {
            $numero = (string) data_get($partage, 'phone_number');
            $trouve = $this->contactParNumero($numero);

            MessageTelegram::firstOrCreate(
                ['chat_id' => $chatId, 'sens' => MessageTelegram::ENTRANT, 'telegram_message_id' => (string) data_get($message, 'message_id')],
                ['contact_id' => $trouve?->id, 'type' => 'texte', 'texte' => 'Numéro partagé : '.$numero, 'expediteur' => $expediteur ?: null, 'traite_le' => now()],
            );

            if ($trouve) {
                $this->relier($trouve, $chatId, $expediteur);
                $this->repondre($telegram, $chatId, 'Merci '.($trouve->prenom ?: $trouve->nomComplet())
                    .', je vous ai reconnu(e). Vous pouvez m’écrire ici vos questions, je vous répondrai personnellement. Laurence', ['remove_keyboard' => true]);
            } else {
                $this->repondre($telegram, $chatId, 'Merci. Je ne retrouve pas ce numéro dans mes contacts, mais votre message est bien arrivé : je vous répondrai personnellement. Laurence', ['remove_keyboard' => true]);
            }

            return response()->json(['ok' => true]);
        }

        // Compte inconnu du robot mais entré dans un canal avec son lien d'accès : on le reconnaît.
        if (! $contact && ($contact = $this->contactParCanal($userId))) {
            $this->relier($contact, $chatId, $expediteur);
        }

        $type = match (true) {
            data_get($message, 'text') !== null => 'texte',
            data_get($message, 'voice') !== null, data_get($message, 'audio') !== null => 'vocal',
            data_get($message, 'photo') !== null => 'photo',
            data_get($message, 'video') !== null, data_get($message, 'video_note') !== null => 'video',
            data_get($message, 'document') !== null => 'document',
            default => 'autre',
        };

        // firstOrCreate : Telegram renvoie un message tant qu'il n'a pas reçu de réponse 200.
        $ligne = MessageTelegram::firstOrCreate(
            ['chat_id' => $chatId, 'sens' => MessageTelegram::ENTRANT, 'telegram_message_id' => (string) data_get($message, 'message_id')],
            ['contact_id' => $contact?->id, 'type' => $type, 'texte' => $texte !== '' ? $texte : null, 'expediteur' => $expediteur ?: null],
        );

        if (! $contact && $ligne->wasRecentlyCreated
            && MessageTelegram::where('chat_id', $chatId)->where('sens', MessageTelegram::ENTRANT)->count() === 1) {
            $this->demanderNumero($telegram, $chatId, 'Bonjour, j’ai bien reçu votre message.');
        }

        return response()->json(['ok' => true]);
    }

    /** @param  array<string, mixed>  $post */
    private function enregistrerPratique(ClientTelegram $telegram, CanalTelegram $canal, array $post, string $texte): void
    {
        $titre = trim((string) preg_replace('/#pratique\b/iu', '', strtok($texte, "\n") ?: ''));
        $type = match (true) {
            data_get($post, 'voice') !== null, data_get($post, 'audio') !== null => 'vocal',
            data_get($post, 'video') !== null, data_get($post, 'video_note') !== null => 'video',
            data_get($post, 'document') !== null => 'pdf',
            data_get($post, 'photo') !== null => 'photo',
            default => 'texte',
        };

        $pratique = PratiqueTelegram::firstOrCreate(
            ['canal_telegram_id' => $canal->id, 'message_id' => (string) data_get($post, 'message_id')],
            ['titre' => $titre !== '' ? mb_substr($titre, 0, 255) : null, 'type' => $type, 'publie_le' => now()],
        );

        if (! $pratique->wasRecentlyCreated) {
            return;
        }

        // En cas de refus, la raison est gardée et affichée dans Réglages → Telegram.
        $pratique->setRelation('canal', $canal);
        $pratique->ajouterBouton($telegram);

        // Le contenu prévu ce jour-là dans le calendrier du trimestre passe en « Publié ».
        $contenu = Contenu::query()
            ->whereNull('pratique_telegram_id')
            ->where('statut', '!=', 'publie')
            ->whereDate('date_prevue', now()->toDateString())
            ->whereHas('seance', fn ($q) => $q->where('canal_telegram_id', $canal->id))
            ->orderBy('id')
            ->first();
        $contenu?->update(['statut' => 'publie', 'pratique_telegram_id' => $pratique->id]);
    }

    /** @param  array<string, mixed>  $clic */
    private function noterPratiqueFaite(ClientTelegram $telegram, array $clic): void
    {
        $userId = (string) data_get($clic, 'from.id');
        $reponse = '';

        if (preg_match('/^fait:(\d+)$/', (string) data_get($clic, 'data'), $m) && $userId !== ''
            && ($pratique = PratiqueTelegram::find((int) $m[1]))) {
            $inscription = Inscription::where('acces_telegram_id', $userId)
                ->whereHas('seance', fn ($q) => $q->where('canal_telegram_id', $pratique->canal_telegram_id))
                ->latest('id')
                ->first();

            $fait = PratiqueFaite::firstOrCreate(
                ['pratique_telegram_id' => $pratique->id, 'telegram_user_id' => $userId],
                [
                    'inscription_id' => $inscription?->id,
                    'contact_id' => $inscription?->contact_id ?? Contact::where('telegram_id', $userId)->value('id'),
                    'fait_le' => now(),
                ],
            );

            $reponse = $fait->wasRecentlyCreated ? 'Bravo, c’est noté. Belle pratique !' : 'C’est déjà noté, merci !';
        }

        try {
            $telegram->repondreBouton((string) data_get($clic, 'id'), $reponse);
        } catch (Throwable) {
            // Sans gravité : le clic est enregistré de toute façon.
        }
    }

    /** @param  array<string, mixed>  $chat */
    private function memoriserCanal(array $chat, bool $actif): ?CanalTelegram
    {
        if (! in_array($chat['type'] ?? null, ['channel', 'supergroup', 'group'], true) || ! isset($chat['id'])) {
            return null;
        }

        return CanalTelegram::updateOrCreate(
            ['chat_id' => (string) $chat['id']],
            ['titre' => isset($chat['title']) ? mb_substr((string) $chat['title'], 0, 255) : null, 'type' => (string) $chat['type'], 'actif' => $actif],
        );
    }

    /**
     * Quelqu'un ouvre le lien d'entrée d'un encart : sa fiche est créée (ou
     * retrouvée), sa demande arrive dans « Questions reçues sur Telegram », et le
     * robot lui envoie l'encart (image, texte, bouton du lien).
     *
     * @param  array<string, mixed>  $message
     */
    private function accueillirParEncart(ClientTelegram $telegram, Encart $encart, array $message, ?Contact $contact, string $chatId, string $expediteur): void
    {
        $prenom = trim((string) data_get($message, 'from.first_name', ''));

        if (! $contact) {
            $nom = trim((string) data_get($message, 'from.last_name', ''));
            $pseudo = (string) data_get($message, 'from.username', '');
            $contact = Contact::create([
                'type' => Contact::TYPE_PERSONNE,
                'prenom' => $prenom !== '' ? $prenom : null,
                'nom' => $nom !== '' ? $nom : ($pseudo !== '' ? '@'.$pseudo : 'Contact Telegram'),
                'origine' => 'autre_reseau',
                'origine_precision' => 'Telegram, lien « '.$encart->nom.' »',
                'url_profil' => $pseudo !== '' ? 'https://t.me/'.$pseudo : null,
                'encart_entree_id' => $encart->id,
            ]);
        } elseif ($contact->encart_entree_id === null) {
            $contact->update(['encart_entree_id' => $encart->id]);
        }

        $this->relier($contact, $chatId, $expediteur);

        MessageTelegram::firstOrCreate(
            ['chat_id' => $chatId, 'sens' => MessageTelegram::ENTRANT, 'telegram_message_id' => (string) data_get($message, 'message_id')],
            ['contact_id' => $contact->id, 'type' => 'texte', 'texte' => 'A demandé « '.$encart->nom.' » (lien d’entrée)', 'expediteur' => $expediteur ?: null],
        );

        $texte = $encart->textePour($contact->prenom ?: $prenom);
        $clavier = filled($encart->lien_url)
            ? ['inline_keyboard' => [[['text' => $encart->lien_libelle ?: 'En savoir plus', 'url' => $encart->lien_url]]]]
            : null;

        try {
            if (filled($encart->image) && Storage::disk('local')->exists($encart->image)) {
                $longue = mb_strlen($texte) > 1024;
                $telegram->envoyerPhoto($chatId, Storage::disk('local')->get($encart->image), basename($encart->image),
                    $longue ? null : $texte, $longue ? null : $clavier);
                if ($longue) {
                    $telegram->envoyer($chatId, $texte, $clavier);
                }
            } else {
                $telegram->envoyer($chatId, $texte, $clavier);
            }
        } catch (Throwable) {
            // Sans gravité : la demande est enregistrée, Laurence peut répondre depuis la fiche.
        }
    }

    /** Relie un compte Telegram à une fiche, et lui rattache ses messages déjà reçus. */
    private function relier(Contact $contact, string $chatId, string $expediteur): void
    {
        Contact::where('telegram_id', $chatId)->whereKeyNot($contact->id)
            ->update(['telegram_id' => null, 'telegram_nom' => null]);
        $contact->forceFill(['telegram_id' => $chatId, 'telegram_nom' => $expediteur ?: null])->save();
        MessageTelegram::where('chat_id', $chatId)->whereNull('contact_id')->update(['contact_id' => $contact->id]);
    }

    /** Contact entré dans un canal avec son lien d'accès personnel, depuis ce compte Telegram. */
    private function contactParCanal(string $userId): ?Contact
    {
        if ($userId === '') {
            return null;
        }

        return Inscription::where('acces_telegram_id', $userId)->latest('id')->first()?->contact;
    }

    /** Contact dont le téléphone correspond au numéro partagé (un seul, sinon personne). */
    private function contactParNumero(string $numero): ?Contact
    {
        $chiffres = preg_replace('/\D+/', '', $numero) ?? '';
        if (strlen($chiffres) < 9) {
            return null;
        }

        $trouves = Contact::actifs()->whereNotNull('telephone')->where('telephone', '!=', '')->get()
            ->filter(fn (Contact $c) => $c->numeroWhatsapp() === $chiffres);

        return $trouves->count() === 1 ? $trouves->first() : null;
    }

    /** Propose au compte inconnu de partager son numéro pour être reconnu. */
    private function demanderNumero(ClientTelegram $telegram, string $chatId, string $debut): void
    {
        $this->repondre($telegram, $chatId,
            $debut.' Pour que je vous reconnaisse, appuyez sur « Partager mon numéro » ci-dessous, ou ouvrez le lien personnel que je vous ai envoyé. Laurence',
            ['keyboard' => [[['text' => '📱 Partager mon numéro', 'request_contact' => true]]], 'one_time_keyboard' => true, 'resize_keyboard' => true],
        );
    }

    /**
     * Réponse automatique : un échec d'envoi ne doit pas faire échouer la réception.
     *
     * @param  array<string, mixed>|null  $clavier
     */
    private function repondre(ClientTelegram $telegram, string $chatId, string $texte, ?array $clavier = null): void
    {
        try {
            $telegram->envoyer($chatId, $texte, $clavier);
        } catch (Throwable) {
            // Sans gravité : le message reçu est enregistré de toute façon.
        }
    }
}
