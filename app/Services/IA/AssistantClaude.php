<?php

namespace App\Services\IA;

use App\Models\Contact;
use App\Models\Parametre;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Assistant IA propulsé par l'API Claude (Anthropic), appelée en HTTP (sans
 * dépendance Composer). La clé et le modèle viennent des réglages (chiffrés).
 * L'assistant propose du texte ; il n'envoie jamais d'e-mail.
 */
class AssistantClaude implements AssistantIA
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    private const VERSION = '2023-06-01';

    /** Modèle économique par défaut (modifiable dans les réglages). */
    private const MODELE_DEFAUT = 'claude-haiku-5-5';

    public function analyser(Contact $contact): ResultatAnalyse
    {
        $p = Parametre::instance();

        $systeme = <<<'TXT'
            Tu es l'assistant de suivi commercial de Laurence (coach bien-être « Prana Vidya »
            et créatrice de sites web). Tu analyses un fil d'e-mails avec un contact et tu aides
            Laurence à savoir quoi faire. N'invente AUCUN fait : appuie-toi sur le fil d'e-mails
            ET sur l'« Offre de référence » ci-dessous quand elle est fournie.
            Réponds UNIQUEMENT par un objet JSON avec les clés :
            - "resume" : 3 lignes max, où en est la relation.
            - "verdict" : faut-il relancer et pourquoi (1-2 phrases).
            - "delai" : quand relancer (ex. "sous 2 jours"), ou null.
            - "brouillon" : un message en français, chaleureux et professionnel, prêt à envoyer,
              et COURT : vise 150 mots, 220 au maximum. Réponds précisément à la demande SANS
              recopier tout le détail de l'offre : si on te demande le programme, donne un aperçu
              de 3-4 lignes (les grandes étapes, pas le détail des techniques) et renvoie vers le
              lien « programme » s'il existe. Reprends les faits (dates, tarifs) depuis l'« Offre
              de référence » ; si une info manque, écris « [à compléter] » (n'invente jamais un
              prix ou une date). Termine TOUJOURS tes phrases (ne t'arrête jamais au milieu d'une
              phrase) et garde le message assez court pour tenir en entier.
            - "intention" : l'intention principale du dernier message du contact, UNE valeur parmi
              "nouveau_prospect", "question", "demande_devis", "prise_rdv", "reclamation",
              "remerciement", "paiement", "relance", "autre".
            - "temperature_conseillee" : chaleur du lead, UNE valeur parmi "chaud", "eleve",
              "moyen", "a_qualifier", ou null si on ne peut pas juger.
            - "etape_conseillee" : étape de pipeline suggérée d'après le contenu, UNE valeur parmi
              "nouveau", "qualifie", "proposition", "gagne", "perdu", ou null.
            - "infos_cles" : objet {"budget": texte|null, "delai": texte|null,
              "dates_rdv": [liste de dates/créneaux mentionnés], "decisions": texte|null}.
            - "promesses" : liste d'objets {"texte": ce que Laurence ou le contact s'est engagé à
              faire, "echeance": "AAAA-MM-JJ" si une date est déductible, sinon null}. [] si aucune.
            - "rdv" : objet {"demande": true/false s'il y a une demande/prise de RDV,
              "date": "AAAA-MM-JJ" si une date est fixée/proposée sinon null, "details": texte|null}.
            Laisse une valeur vide/nulle plutôt que d'inventer.
            TXT;

        $utilisateur = $this->contexteContact($contact, $p)."\n\n"
            .$this->contexteOffre($contact)
            .$this->transcription($contact);

        // Grande marge : l'offre de référence peut allonger le brouillon. En cas de
        // coupure, decoderJson tente de réparer le JSON (voir plus bas).
        $texte = $this->envoyer($p, $systeme, $utilisateur, 4096);
        $json = $this->decoderJson($texte);

        // Repli propre : on n'affiche JAMAIS le texte brut (plein de \n et
        // d'accolades) ; un message clair invite à relancer si besoin.
        $resume = filled($json['resume'] ?? null)
            ? (string) $json['resume']
            : "L'analyse n'a pas pu être lue entièrement (réponse trop longue). Clique à nouveau sur « Analyser ».";

        return new ResultatAnalyse(
            resume: $resume,
            verdict: (string) ($json['verdict'] ?? ''),
            delaiConseille: isset($json['delai']) ? (string) $json['delai'] : null,
            brouillon: (string) ($json['brouillon'] ?? ''),
            modele: $this->modele($p),
            intention: $this->normaliserIntention($json['intention'] ?? null),
            temperatureConseillee: $this->valeurParmi($json['temperature_conseillee'] ?? null, ['chaud', 'eleve', 'moyen', 'a_qualifier']),
            etapeConseillee: $this->valeurParmi($json['etape_conseillee'] ?? null, ['nouveau', 'qualifie', 'proposition', 'gagne', 'perdu']),
            infosCles: is_array($json['infos_cles'] ?? null) ? $json['infos_cles'] : [],
            promesses: $this->normaliserPromesses($json['promesses'] ?? null),
            rdv: is_array($json['rdv'] ?? null) ? $json['rdv'] : [],
        );
    }

    /** Garde la valeur si elle fait partie de la liste autorisée, sinon null. */
    private function valeurParmi(mixed $valeur, array $autorisees): ?string
    {
        $valeur = is_string($valeur) ? strtolower(trim($valeur)) : null;

        return ($valeur !== null && in_array($valeur, $autorisees, true)) ? $valeur : null;
    }

    private function normaliserIntention(mixed $valeur): ?string
    {
        $valeur = is_string($valeur) ? strtolower(trim($valeur)) : null;

        return $valeur !== null && array_key_exists($valeur, \App\Models\Analyse::INTENTIONS)
            ? $valeur
            : ($valeur !== null && $valeur !== '' ? 'autre' : null);
    }

    /**
     * Normalise les promesses en liste de {texte, echeance}.
     *
     * @return list<array{texte: string, echeance: ?string}>
     */
    private function normaliserPromesses(mixed $valeur): array
    {
        if (! is_array($valeur)) {
            return [];
        }

        $out = [];
        foreach ($valeur as $item) {
            if (is_array($item) && filled($item['texte'] ?? null)) {
                $echeance = $item['echeance'] ?? null;
                $out[] = [
                    'texte' => (string) $item['texte'],
                    'echeance' => is_string($echeance) && trim($echeance) !== '' ? trim($echeance) : null,
                ];
            }
        }

        return $out;
    }

    public function redigerProspection(Contact $contact, ?string $angle = null, ?int $categorieId = null, bool $avecVocal = true): ResultatProspection
    {
        $p = Parametre::instance();

        $contact->loadMissing('categorie.pole');
        // L'offre présentée : la catégorie choisie (ex. prospection de salle pour
        // telle offre), sinon celle du contact.
        $cat = $categorieId ? \App\Models\Categorie::with('pole')->find($categorieId) : $contact->categorie;
        $aOffre = $cat && (filled($cat->offre) || ! empty($cat->liens));

        if (! $aOffre && blank($p->pitch_prospection)) {
            throw new RuntimeException('Renseigne l’« Offre & liens » de la catégorie de ce contact dans les Réglages (ou, à défaut, une note générale).');
        }

        $systeme = <<<'TXT'
            Tu es l'assistant de Laurence (coach bien-être « Prana Vidya »). Pour ce mail, tu combines
            l'expertise d'un rédacteur en copywriting et d'un spécialiste du marketing bienveillant.
            Rédige un brouillon de mail de PROSPECTION en français adressé au contact ci-dessous, pour
            lui présenter L'OFFRE DÉCRITE DANS LE CONTEXTE (section « offre & liens », source
            principale) et l'inviter à la découvrir. L'objet comme le corps doivent porter sur CETTE
            offre précise (celle de la catégorie du contact), jamais sur une autre offre, et ne la
            présente pas comme une formation si ce n'en est pas une.
            Appuie-toi uniquement sur « l'offre & les liens » et le contexte du contact fournis :
            n'invente aucun fait, prix ou date qui n'y figure pas. Tu ne peux PAS ouvrir les liens :
            fonde-toi sur la description fournie et présente les liens comme des appels à l'action.
            Écris chaque lien sous la forme [texte cliquable](adresse) : un texte court de
            2 à 5 mots (ex. [Découvrir la journée](https://…), [Réserver une visio](https://…)), en
            reprenant le libellé fourni s'il y en a un. N'écris jamais une adresse web en clair, et ne
            rends pas toute une phrase cliquable.
            Style : expert, crédible et chaleureux, JAMAIS
            insistant ni trop commercial ; donne sincèrement envie avec une invitation claire et
            motivante. Personnalise avec les infos du contact. Rédige un mail COMPLET et termine
            toujours tes phrases (ne t'arrête jamais au milieu d'une phrase). Réponds UNIQUEMENT par
            un objet JSON avec les clés "objet" (court, engageant et centré sur l'offre) et "corps"
            (le mail complet, signé « Laurence »).
            TXT;

        $utilisateur = $this->contexteProspection($contact, $p, $angle, $cat);

        // Instagram, LinkedIn ou téléphone : on prépare aussi le script d'un vocal
        // (pas pour un lot de mails, déposés directement dans les brouillons).
        $canaux = $avecVocal ? array_keys($contact->canauxVocal()) : [];
        if ($canaux !== []) {
            $systeme .= "\n".self::CONSIGNE_VOCAL;
            $utilisateur .= "\n\n### Message vocal\nCanaux où Laurence peut laisser le vocal : "
                .implode(', ', $canaux).'. Écris le script pour le premier canal de la liste.';
        }

        $texte = $this->envoyer($p, $systeme, $utilisateur, 8000);
        $json = $this->decoderJson($texte);

        $objetDefaut = $cat ? 'Découvrir « '.$cat->libelleComplet().' »' : 'Une proposition pour vous';

        return new ResultatProspection(
            objet: (string) ($json['objet'] ?? $objetDefaut),
            corps: filled($json['corps'] ?? null)
                ? (string) $json['corps']
                : 'Le brouillon n’a pas pu être généré entièrement. Clique à nouveau sur « Rédiger ».',
            modele: $this->modele($p),
            vocal: $canaux !== [] && filled($json['vocal'] ?? null) ? trim((string) $json['vocal']) : null,
        );
    }

    /**
     * Consigne du script de vocal (Instagram, LinkedIn, WhatsApp) : ~30 secondes,
     * écrit pour être dit, avec la structure de Laurence.
     */
    private const CONSIGNE_VOCAL = <<<'TXT'
        En plus, ajoute au JSON une clé "vocal" : le SCRIPT d'un message vocal d'environ
        30 secondes (70 à 85 mots, pas plus) que Laurence enregistrera elle-même et laissera
        sur le canal indiqué. Il est écrit pour être DIT, pas lu : phrases courtes, mots
        simples, vouvoiement, ton chaleureux et naturel, comme si elle parlait à quelqu'un
        qu'elle apprécie. Une phrase par ligne, sans titres, sans minutage, sans crochets,
        sans émoji, sans lien ni adresse web (on ne clique pas dans un vocal), sans prix.
        Suis ces quatre temps :
        1. Accroche (≈ 5 s) : « Bonjour [prénom], c'est Laurence, de Prana Vidya. » puis
           pourquoi un vocal : plus simple et plus humain qu'un long message écrit. Pas de
           « je me permets » ni d'excuse.
        2. Le lien avec la personne (≈ 10 s) : UN détail précis et vrai tiré du contexte
           (fait observé, discipline, métier, publication, canal où on l'a vue). Si elle
           accompagne les autres (soin, écoute, enseignement, RH, management) : quand on
           donne beaucoup aux autres, on a besoin d'un moment pour se recentrer. Si elle
           s'intéresse déjà au bien-être ou au yoga : pars de cet intérêt. N'invente rien :
           sans détail précis, reste général et sincère.
        3. La proposition (≈ 10 s) : l'offre du contexte, avec sa date et son lieu SEULEMENT
           s'ils y figurent, et le bénéfice concret (ex. repartir avec une routine simple de
           quelques minutes à refaire chez soi, sans prérequis). Aucune promesse de soin,
           de guérison ni de résultat sur la santé.
        4. L'appel à l'action doux (≈ 5 s) : une seule question facile, par exemple
           « Si ça vous parle, répondez-moi simplement "oui" et je vous envoie le programme. »,
           puis une porte de sortie légère (« et si ce n'est pas le moment, aucun souci ») et
           « Belle journée ! ».
        Le canal compte : sur LinkedIn, ton un peu plus professionnel ; sur Instagram ou
        WhatsApp, plus spontané. Si le prénom est inconnu, commence par « Bonjour, c'est
        Laurence ».
        TXT;

    public function redigerVocalRelance(Contact $contact): string
    {
        $p = Parametre::instance();

        $contact->loadMissing('emails');
        $dernierEnvoye = $contact->emails
            ->filter(fn ($m) => ! $m->estEntrant())
            ->sortByDesc('date_email')
            ->first();

        if (! $dernierEnvoye) {
            throw new RuntimeException('Aucun e-mail envoyé à ce contact : il n’y a rien à relancer.');
        }

        $canaux = array_keys($contact->canauxVocal());

        $systeme = <<<'TXT'
            Tu es l'assistant de Laurence (« Prana Vidya » : yoga, aura et chakras ; et création de
            sites WordPress). Elle a envoyé un e-mail à ce contact, resté SANS RÉPONSE. Écris le
            SCRIPT d'un message vocal de RELANCE d'environ 30 secondes (70 à 85 mots, pas plus),
            en français, qu'elle enregistrera elle-même et laissera sur le canal indiqué.
            Lis d'abord le fil ci-dessous, surtout le DERNIER mail ENVOYÉ : c'est lui que tu relances.
            Le script est écrit pour être DIT, pas lu : phrases courtes, mots simples, vouvoiement
            (sauf si le fil tutoie), ton chaleureux et naturel. Une phrase par ligne, sans titres,
            sans minutage, sans crochets, sans émoji, sans lien ni adresse web, sans prix.
            Suis ces quatre temps :
            1. Accroche (≈ 5 s) : « Bonjour [prénom], c'est Laurence, de Prana Vidya. » (ou de son
               activité web si le mail portait sur un site), et pourquoi un vocal : plus simple et
               plus humain qu'un message écrit. Pas de « je me permets » ni d'excuse.
            2. Le rappel du mail (≈ 10 s) : dis que tu lui as écrit il y a quelques jours (ou
               semaines, selon la date) au sujet de [ce que proposait le mail, en une phrase], sans
               reproche ni culpabilisation (ex. « je sais que les boîtes mail débordent vite »).
               Reprends UN détail précis et vrai du mail ou du contact pour montrer que ce n'est
               pas un message de masse.
            3. La proposition (≈ 10 s) : redis en une phrase le bénéfice concret de ce qui était
               proposé, avec la date ou le lieu SEULEMENT s'ils figurent dans le fil. Aucune promesse
               de soin, de guérison ni de résultat sur la santé. N'invente rien.
            4. L'appel à l'action doux (≈ 5 s) : une seule question facile (ex. « Si ça vous parle,
               répondez-moi simplement "oui" et je vous renvoie les infos. »), puis une porte de
               sortie légère (« et si ce n'est pas le moment, aucun souci, je ne vous embête plus »)
               et « Belle journée ! ».
            Le canal compte : sur LinkedIn, ton un peu plus professionnel ; sur Instagram ou
            WhatsApp, plus spontané. Si le prénom est inconnu, commence par « Bonjour, c'est
            Laurence ». Réponds UNIQUEMENT par le texte du script, sans guillemets ni commentaire.
            TXT;

        $lignes = ['### Contact', 'Nom : '.$contact->nomComplet()];
        foreach (['prenom' => 'Prénom', 'fonction' => 'Fonction', 'discipline' => 'Discipline', 'fait_observe' => 'Fait observé', 'notes' => 'Notes internes'] as $champ => $libelle) {
            if (filled($contact->{$champ})) {
                $lignes[] = $libelle.' : '.$contact->{$champ};
            }
        }
        $lignes[] = 'Canal du vocal : '.($canaux[0] ?? 'WhatsApp').($canaux !== [] ? ' (autres possibles : '.implode(', ', $canaux).')' : '');
        $lignes[] = 'Date du dernier mail envoyé : '.($dernierEnvoye->date_email?->format('d/m/Y') ?? 'inconnue')
            .' (aujourd\'hui : '.now()->format('d/m/Y').')';
        $lignes[] = '';
        $lignes[] = $this->transcription($contact);

        $texte = trim($this->envoyer($p, $systeme, implode("\n", $lignes), 1200));

        // Guillemets éventuels autour du script.
        return trim((string) preg_replace('/^["«“]\s*|\s*["»”]$/u', '', $texte));
    }

    public function redigerMailRelance(Contact $contact): ResultatProspection
    {
        $p = Parametre::instance();

        $contact->loadMissing('emails');
        $dernierEnvoye = $contact->emails
            ->filter(fn ($m) => ! $m->estEntrant())
            ->sortByDesc('date_email')
            ->first();

        if (! $dernierEnvoye) {
            throw new RuntimeException('Aucun e-mail envoyé à ce contact : il n’y a rien à relancer.');
        }

        $systeme = <<<'TXT'
            Tu es l'assistant de Laurence (« Prana Vidya » : yoga, aura et chakras ; et création de
            sites WordPress). Elle a envoyé un e-mail à ce contact, resté SANS RÉPONSE. Rédige, en
            son nom, un MAIL DE RELANCE en français. Lis d'abord le fil ci-dessous, surtout le
            DERNIER mail ENVOYÉ : c'est lui que tu relances.
            Règles :
            - COURT : 60 à 120 mots. Une relance se lit en quelques secondes.
            - Commence par rappeler simplement le mail précédent (ex. « Je reviens vers vous au
              sujet de… »), sans reproche ni culpabilisation (pas de « sans nouvelles de vous »,
              ni « je me permets de vous relancer »).
            - Redis en une phrase le bénéfice concret de ce qui était proposé, avec un détail
              précis et vrai du mail ou du contact. Date, lieu, prix SEULEMENT s'ils figurent dans
              le fil. N'invente rien. Aucune promesse de soin ni de résultat sur la santé.
            - Si un lien figurait dans le mail précédent, reprends-le sous la forme [texte cliquable](adresse),
              avec un texte court de 2 à 5 mots (ex. [Découvrir la journée](https://…)) : jamais
              d'adresse en clair, jamais une phrase entière cliquable.
            - Termine par UNE question facile à laquelle on répond en un mot, puis une porte de
              sortie légère (« si ce n'est pas le moment, aucun souci »). Signe « Laurence ».
            - Vouvoiement, sauf si le fil tutoie. Ton chaleureux, simple, jamais insistant.
            - L'objet reprend celui du dernier mail envoyé, précédé de « Re: ».
            Réponds UNIQUEMENT par un objet JSON avec les clés "objet" et "corps".
            TXT;

        $lignes = ['### Contact', 'Nom : '.$contact->nomComplet()];
        foreach (['prenom' => 'Prénom', 'fonction' => 'Fonction', 'discipline' => 'Discipline', 'fait_observe' => 'Fait observé', 'notes' => 'Notes internes'] as $champ => $libelle) {
            if (filled($contact->{$champ})) {
                $lignes[] = $libelle.' : '.$contact->{$champ};
            }
        }
        $lignes[] = 'Date du dernier mail envoyé : '.($dernierEnvoye->date_email?->format('d/m/Y') ?? 'inconnue')
            .' (aujourd\'hui : '.now()->format('d/m/Y').')';
        $lignes[] = '';
        $lignes[] = $this->transcription($contact);

        $json = $this->decoderJson($this->envoyer($p, $systeme, implode("\n", $lignes), 8000));

        $objetDefaut = 'Re: '.($dernierEnvoye->objet ?: 'mon message');

        return new ResultatProspection(
            objet: filled($json['objet'] ?? null) ? (string) $json['objet'] : $objetDefaut,
            corps: filled($json['corps'] ?? null)
                ? (string) $json['corps']
                : 'La relance n’a pas pu être rédigée entièrement. Clique à nouveau sur « Mail ».',
            modele: $this->modele($p),
        );
    }

    public function redigerReponseTelegram(Contact $contact, string $echange): string
    {
        $p = Parametre::instance();

        $systeme = <<<'TXT'
            Tu es l'assistant de Laurence (enseignante « Prana Vidya »). Rédige, en son nom, un
            brouillon de RÉPONSE au dernier message Telegram du contact, en français. C'est une
            messagerie : réponds en quelques phrases, chaleureuses et concrètes, sans objet ni
            formule de politesse longue. Réponds réellement à la question posée. N'invente AUCUN
            fait, prix, date ou engagement absent de l'échange : si une information manque, dis
            que tu reviens vers la personne. Aucune promesse de soin ni conseil médical. Réponds
            UNIQUEMENT par le texte du message, sans guillemets ni commentaire.
            TXT;

        $lignes = ['### Contact', 'Nom : '.$contact->nomComplet()];
        if (filled($contact->notes)) {
            $lignes[] = 'Notes internes : '.$contact->notes;
        }
        $lignes[] = '';
        $lignes[] = '### Conversation Telegram (du plus ancien au plus récent)';
        $lignes[] = $echange;

        return trim($this->envoyer($p, $systeme, implode("\n", $lignes), 800));
    }

    public function redigerReponse(Contact $contact): ResultatProspection
    {
        $p = Parametre::instance();

        $contact->loadMissing('emails');
        $dernierRecu = $contact->emails
            ->filter(fn ($m) => $m->estEntrant())
            ->sortByDesc('date_email')
            ->first();

        if (! $dernierRecu) {
            throw new RuntimeException('Aucun e-mail reçu de ce contact : il n’y a rien à quoi répondre.');
        }

        $systeme = <<<'TXT'
            Tu es l'assistant de Laurence (coach bien-être « Prana Vidya »). Rédige, en son nom, un
            brouillon de RÉPONSE au DERNIER e-mail REÇU du contact, en français. Réponds réellement
            aux questions et points soulevés dans le fil ci-dessous. Style : chaleureux, professionnel,
            clair et concret, jamais insistant. N'invente AUCUN fait, prix, date ou engagement qui ne
            figure pas dans le fil : si une information manque, propose d'en convenir ensemble plutôt
            que de l'inventer. Si tu donnes un lien, écris-le [texte cliquable](adresse) avec un texte
            court de 2 à 5 mots, jamais d'adresse en clair. Rédige un mail COMPLET et termine toujours
            tes phrases, signé « Laurence ».
            Réponds UNIQUEMENT par un objet JSON avec les clés "objet" (commence par « Re: » si pertinent)
            et "corps" (le mail complet).
            TXT;

        $lignes = ['### Contact', 'Nom : '.$contact->nomComplet()];
        if (filled($contact->notes)) {
            $lignes[] = 'Notes internes : '.$contact->notes;
        }
        $lignes[] = '';
        $lignes[] = $this->transcription($contact);
        $utilisateur = implode("\n", $lignes);

        $texte = $this->envoyer($p, $systeme, $utilisateur, 8000);
        $json = $this->decoderJson($texte);

        $objetDefaut = 'Re: '.($dernierRecu->objet ?: 'votre message');

        return new ResultatProspection(
            objet: (string) ($json['objet'] ?? $objetDefaut),
            corps: filled($json['corps'] ?? null)
                ? (string) $json['corps']
                : 'Le brouillon n’a pas pu être généré entièrement. Clique à nouveau sur « Proposer une réponse ».',
            modele: $this->modele($p),
        );
    }

    public function devinerProspect(string $adresse, ?string $corps): array
    {
        $p = Parametre::instance();

        $systeme = <<<'TXT'
            Tu analyses un e-mail reçu d'une personne inconnue, pour aider à pré-remplir une fiche
            contact. À partir de l'ADRESSE e-mail et du MESSAGE (surtout la SIGNATURE en fin de mail),
            déduis UNIQUEMENT ce qui est explicitement présent : prénom, nom, entreprise/structure,
            fonction, téléphone. N'invente RIEN : laisse null tout ce qui n'est pas clairement indiqué.
            Ne devine pas un téléphone, et ne force pas un nom à partir de la seule adresse si ce n'est
            pas évident. Réponds UNIQUEMENT par un objet JSON avec les clés "prenom", "nom",
            "entreprise", "fonction", "telephone" (chaîne, ou null si inconnu).
            TXT;

        $utilisateur = 'Adresse e-mail : '.$adresse."\n\nMessage reçu :\n".($corps ?: '(aucun corps disponible)');

        $texte = $this->envoyer($p, $systeme, $utilisateur, 500);
        $json = $this->decoderJson($texte);

        $val = fn (string $cle): ?string => filled($json[$cle] ?? null) ? trim((string) $json[$cle]) : null;

        return [
            'prenom' => $val('prenom'),
            'nom' => $val('nom'),
            'entreprise' => $val('entreprise'),
            'fonction' => $val('fonction'),
            'telephone' => $val('telephone'),
        ];
    }

    public function suggestions(array $contexte): array
    {
        $p = Parametre::instance();

        $systeme = <<<'TXT'
            Tu es l'assistant de Laurence (coach bien-être « Prana Vidya » + activité digitale).
            À partir du CONTEXTE complet de sa journée (tâches à faire et EN RETARD, réponses dues,
            contacts à relancer, opportunités qui STAGNENT, leads chauds sans suite, intéressés d'une
            session passée, prospects à créer, sessions à venir avec des places), établis son PLAN DU
            JOUR : jusqu'à 6 actions concrètes, CLASSÉES par priorité, la plus urgente d'abord.
            Règles :
            - Mets d'abord les RETARDS et les RISQUES (tâche en retard, deal qui stagne, lead chaud
              qui refroidit).
            - CROISE les signaux quand c'est pertinent : si une opportunité stagne ET que le contact
              n'a pas répondu, fais-en UNE seule action prioritaire.
            - Pour une session à venir avec des places, propose d'y inviter un intéressé pertinent.
            - Chaque action = une phrase courte et actionnable, en français, qui NOMME la personne,
              l'opportunité ou la session concernée.
            - N'invente RIEN qui ne soit pas dans le contexte. S'il n'y a rien à faire, renvoie un
              tableau vide.
            Réponds UNIQUEMENT par un tableau JSON de chaînes (une action par chaîne).
            TXT;

        $texte = $this->envoyer($p, $systeme, json_encode($contexte, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}', 900);
        $json = $this->decoderJson($texte);

        if (array_is_list($json)) {
            return array_values(array_map('strval', $json));
        }

        return isset($json['suggestions']) && is_array($json['suggestions'])
            ? array_values(array_map('strval', $json['suggestions']))
            : [];
    }

    /**
     * Si la réponse a été coupée faute de place (limite de longueur atteinte), on
     * redemande une fois avec deux fois plus de place, plutôt que d'afficher un
     * mail interrompu.
     */
    private function envoyer(Parametre $p, string $systeme, string $utilisateur, int $maxTokens): string
    {
        // Certains modèles réfléchissent avant d'écrire : la réflexion compte dans
        // la limite. On laisse toujours assez de place, même pour un texte court.
        $maxTokens = max($maxTokens, self::PLACE_MINIMUM);

        $texte = $this->appelerClaude($p, $systeme, $utilisateur, $maxTokens, $coupe);

        if ($coupe && $maxTokens < 16000) {
            $texte = $this->appelerClaude($p, $systeme, $utilisateur, min(16000, $maxTokens * 2), $coupe);
        }

        if (trim($texte) === '') {
            throw new RuntimeException('L’assistant n’a pas eu la place de terminer sa réponse (modèle '.$this->modele($p).'). '
                .'Réessaie ; si cela se répète, laisse le champ Modèle vide dans les Réglages.');
        }

        return $texte;
    }

    /** Place minimale accordée à une réponse (réflexion comprise). */
    private const PLACE_MINIMUM = 4000;

    private function appelerClaude(Parametre $p, string $systeme, string $utilisateur, int $maxTokens, ?bool &$coupe = null): string
    {
        $cle = $p->secret('anthropic_api_key');

        if (blank($cle)) {
            throw new RuntimeException('Clé API Claude manquante ou illisible : (re)saisis-la dans les Réglages.');
        }

        $reponse = Http::withHeaders([
            'x-api-key' => $cle,
            'anthropic-version' => self::VERSION,
            'content-type' => 'application/json',
        ])->timeout(60)->post(self::URL, [
            'model' => $this->modele($p),
            'max_tokens' => $maxTokens,
            'system' => $systeme,
            'messages' => [
                ['role' => 'user', 'content' => $utilisateur],
            ],
        ]);

        $json = $reponse->json();
        $coupe = data_get($json, 'stop_reason') === 'max_tokens';

        if ($reponse->failed()) {
            $detail = data_get($json, 'error.message') ?? data_get($json, 'error.type') ?? $reponse->status();
            throw new RuntimeException('L’assistant IA a refusé la requête : '.$detail.' (modèle '.$this->modele($p).').');
        }

        // La réponse peut contenir plusieurs blocs (ex. « thinking » puis « text ») :
        // on récupère tout le texte des blocs de type « text ».
        $texte = collect(data_get($json, 'content', []))
            ->filter(fn ($bloc) => is_array($bloc) && ($bloc['type'] ?? '') === 'text')
            ->map(fn ($bloc) => (string) ($bloc['text'] ?? ''))
            ->implode('');

        // Coupée avant d'avoir écrit : envoyer() redemande avec plus de place.
        if (trim($texte) === '' && $coupe) {
            return '';
        }

        if (trim($texte) === '') {
            $cause = data_get($json, 'error.message')
                ?? data_get($json, 'stop_reason')
                ?? 'réponse vide';
            throw new RuntimeException('Réponse inattendue de l’assistant ('.$cause.', modèle '.$this->modele($p).'). '
                .'Vérifie que ce modèle est disponible pour ta clé API, ou laisse le champ Modèle vide.');
        }

        return $texte;
    }

    private function modele(Parametre $p): string
    {
        return filled($p->anthropic_modele) ? $p->anthropic_modele : self::MODELE_DEFAUT;
    }

    /** @return array<mixed> */
    private function decoderJson(string $texte): array
    {
        $texte = trim($texte);

        // Retire une éventuelle clôture markdown ```json … ```
        if (str_starts_with($texte, '```')) {
            $texte = (string) preg_replace('/^```[a-zA-Z]*\s*/', '', $texte);
            $texte = (string) preg_replace('/\s*```$/', '', $texte);
            $texte = trim($texte);
        }

        // Isole le bloc JSON s'il est entouré de texte, puis tente de le lire.
        $candidat = preg_match('/[\{\[].*[\}\]]/s', $texte, $m) === 1 ? $m[0] : $texte;
        $donnees = json_decode($candidat, true);
        if (is_array($donnees)) {
            return $donnees;
        }

        // Réponse probablement coupée : on referme le JSON pour récupérer au
        // moins les premiers champs (résumé, verdict, début du brouillon).
        $donnees = json_decode($this->reparerJsonTronque($texte), true);

        return is_array($donnees) ? $donnees : [];
    }

    /**
     * Répare un objet JSON coupé en pleine réponse : ferme la chaîne en cours
     * puis les tableaux/objets restés ouverts. Permet d'afficher un brouillon
     * (même légèrement tronqué) plutôt qu'un amas de texte brut.
     */
    private function reparerJsonTronque(string $texte): string
    {
        $debut = strpos($texte, '{');
        if ($debut === false) {
            return $texte;
        }

        $s = substr($texte, $debut);
        $pile = [];          // fermetures attendues : '}' ou ']'
        $dansChaine = false;
        $echap = false;

        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $c = $s[$i];

            if ($dansChaine) {
                if ($echap) {
                    $echap = false;
                } elseif ($c === '\\') {
                    $echap = true;
                } elseif ($c === '"') {
                    $dansChaine = false;
                }

                continue;
            }

            match ($c) {
                '"' => $dansChaine = true,
                '{' => $pile[] = '}',
                '[' => $pile[] = ']',
                '}', ']' => array_pop($pile),
                default => null,
            };
        }

        $repare = rtrim($s);

        if ($dansChaine) {
            $repare .= '"'; // referme la chaîne coupée
        } else {
            $repare = (string) preg_replace('/,\s*$/', '', $repare); // virgule traînante
        }

        while (($fermeture = array_pop($pile)) !== null) {
            $repare .= $fermeture;
        }

        return $repare;
    }

    private function contexteContact(Contact $contact, Parametre $p): string
    {
        $lignes = [];
        $lignes[] = 'Contact : '.$contact->nomComplet().' ('.($contact->estEntreprise() ? 'entreprise' : 'personne').')';
        if (filled($contact->email)) {
            $lignes[] = 'E-mail : '.$contact->email;
        }
        $etiquettes = $contact->relationLoaded('etiquettes') ? $contact->etiquettes : $contact->etiquettes()->get();
        if ($etiquettes->isNotEmpty()) {
            $lignes[] = 'Étiquettes : '.$etiquettes->pluck('nom')->implode(', ');
        }
        $lignes[] = 'Liens de réservation disponibles : '
            .'appel visio = '.($p->lien_appel_visio ?: '—').' ; '
            .'séance découverte = '.($p->lien_seance_decouverte ?: '—').' ; '
            .'journée aura = '.($p->lien_journee_aura ?: '—');

        return implode("\n", $lignes);
    }

    /**
     * « Offre de référence » : l'offre et les liens de la catégorie du contact,
     * pour que le brouillon de réponse puisse répondre avec de vraies infos
     * (dates, tarifs, programme, liens). Chaîne vide si rien n'est renseigné.
     */
    private function contexteOffre(Contact $contact): string
    {
        $contact->loadMissing('categorie');
        $cat = $contact->categorie;

        if (! $cat || (blank($cat->offre) && empty($cat->liens))) {
            return '';
        }

        $lignes = ['### Offre de référence — catégorie « '.$cat->libelleComplet().' » (utilise ces faits, n\'invente rien)'];

        if (filled($cat->offre)) {
            $lignes[] = (string) $cat->offre;
        }

        $liens = collect($cat->liens ?? [])->filter(fn ($l) => filled($l['url'] ?? null));
        if ($liens->isNotEmpty()) {
            $lignes[] = 'Liens utiles (à insérer si pertinent) :';
            foreach ($liens as $lien) {
                $libelle = trim((string) ($lien['libelle'] ?? ''));
                $url = trim((string) $lien['url']);
                $lignes[] = '- '.($libelle !== '' ? $libelle.' : ' : '').$url;
            }
        }

        return implode("\n", $lignes)."\n\n";
    }

    private function contexteProspection(Contact $contact, Parametre $p, ?string $angle, ?\App\Models\Categorie $categorie = null): string
    {
        $categorie ??= $contact->relationLoaded('categorie') ? $contact->categorie : $contact->categorie()->first();

        $lignes = [];

        // Source principale : l'offre & les liens de la catégorie du contact.
        if ($categorie && (filled($categorie->offre) || ! empty($categorie->liens))) {
            $lignes[] = '### Offre « '.$categorie->libelleComplet().' » (source principale)';
            if (filled($categorie->offre)) {
                $lignes[] = (string) $categorie->offre;
            }
            $liens = collect($categorie->liens ?? [])
                ->filter(fn ($l) => filled($l['url'] ?? null));
            if ($liens->isNotEmpty()) {
                $lignes[] = 'Liens à insérer dans le mail (comme appels à l\'action) :';
                foreach ($liens as $lien) {
                    $libelle = trim((string) ($lien['libelle'] ?? ''));
                    $url = trim((string) $lien['url']);
                    $lignes[] = '- '.($libelle !== '' ? $libelle.' : ' : '').$url;
                }
            }
        } elseif (filled($p->lien_seance_decouverte)) {
            $lignes[] = '### Lien disponible';
            $lignes[] = 'Séance découverte : '.$p->lien_seance_decouverte;
        }

        // Note générale facultative (ancien « pitch »).
        if (filled($p->pitch_prospection)) {
            $lignes[] = '';
            $lignes[] = '### Note générale de Laurence (contexte complémentaire)';
            $lignes[] = (string) $p->pitch_prospection;
        }

        $lignes[] = '';
        $lignes[] = '### Contact à prospecter';
        $lignes[] = 'Nom : '.$contact->nomComplet();
        if (filled($contact->prenom)) {
            $lignes[] = 'Prénom : '.$contact->prenom;
        }
        if (filled($contact->fonction)) {
            $lignes[] = 'Fonction : '.$contact->fonction;
        }
        if (filled($contact->discipline)) {
            $lignes[] = 'Discipline enseignée : '.$contact->discipline;
        }
        if (filled($contact->libelleExperienceYoga())) {
            $lignes[] = 'Expérience du yoga : '.$contact->libelleExperienceYoga();
        }
        if (filled($contact->fait_observe)) {
            $lignes[] = 'Fait observé (à exploiter pour personnaliser) : '.$contact->fait_observe;
        }
        if (filled($contact->notes)) {
            $lignes[] = 'Notes : '.$contact->notes;
        }
        if ($categorie) {
            $lignes[] = 'Catégorie : '.$categorie->libelleComplet();
        }
        $etiquettes = $contact->relationLoaded('etiquettes') ? $contact->etiquettes : $contact->etiquettes()->get();
        if ($etiquettes->isNotEmpty()) {
            $lignes[] = 'Étiquettes : '.$etiquettes->pluck('nom')->implode(', ');
        }
        if (filled($angle)) {
            $lignes[] = 'Angle souhaité par Laurence : '.$angle;
        }

        return implode("\n", $lignes);
    }

    private function transcription(Contact $contact): string
    {
        $emails = $contact->relationLoaded('emails')
            ? $contact->emails->sortBy('date_email')
            : $contact->emails()->orderBy('date_email')->get();

        $whatsapp = $this->echangesWhatsapp($contact);

        if ($emails->isEmpty()) {
            return "Aucun e-mail échangé pour l'instant.".$whatsapp;
        }

        // On borne le fil aux 15 derniers échanges pour maîtriser la taille.
        $tronque = $emails->count() > 15;
        if ($tronque) {
            $emails = $emails->slice(-15)->values();
        }

        $lignes = ["Fil d'e-mails (du plus ancien au plus récent), CORPS COMPLET de chaque message :"];
        if ($tronque) {
            $lignes[] = '(seuls les 15 derniers e-mails sont repris)';
        }

        foreach ($emails as $mail) {
            $sens = $mail->estEntrant() ? 'REÇU' : 'ENVOYÉ';
            $date = $mail->date_email?->format('d/m/Y') ?? '';
            $objet = $mail->objet ?: '(sans objet)';

            // Corps COMPLET (et non l'aperçu), tronqué par sécurité à 6000 caractères.
            $corps = trim((string) ($mail->corps ?? ''));
            if ($corps === '') {
                $corps = trim((string) ($mail->extrait ?? ''));
            }
            if (mb_strlen($corps) > 6000) {
                $corps = mb_substr($corps, 0, 6000)."\n[…message tronqué…]";
            }

            $lignes[] = '';
            $lignes[] = "----- [$sens le $date] Objet : $objet -----";
            $lignes[] = $corps !== '' ? $corps : '(corps vide)';
        }

        return implode("\n", $lignes).$whatsapp;
    }

    /**
     * Échanges WhatsApp notés à la main sur la fiche (les 5 derniers), ajoutés au
     * contexte : le CRM ne lit pas WhatsApp, ces notes en tiennent lieu.
     */
    private function echangesWhatsapp(Contact $contact): string
    {
        $notes = \App\Models\Activite::where('contact_id', $contact->id)
            ->where('titre', 'like', \App\Models\Activite::TITRE_WHATSAPP.'%')
            ->whereNotNull('notes')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->reverse();

        if ($notes->isEmpty()) {
            return '';
        }

        $lignes = ['', '', 'Échanges WhatsApp notés par Laurence (du plus ancien au plus récent) :'];
        foreach ($notes as $note) {
            $lignes[] = '';
            $lignes[] = '----- ['.$note->titre.'] -----';
            // Les messages les plus récents sont en fin de note : on garde la fin.
            $lignes[] = mb_substr(trim((string) $note->notes), -4000);
        }

        return implode("\n", $lignes);
    }
}
