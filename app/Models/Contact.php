<?php

namespace App\Models;

use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un contact : une PERSONNE ou une ENTREPRISE (modèle unique, cf. plan §1).
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    public const TYPE_PERSONNE = 'personne';

    public const TYPE_ENTREPRISE = 'entreprise';

    /** Températures d'un lead : libellé + classe d'avatar (couleur). */
    public const TEMPERATURES = [
        'chaud' => ['Client chaud', 'terra'],
        'eleve' => ['Intérêt élevé', 'mint'],
        'moyen' => ['Intérêt moyen', 'lav'],
        'a_qualifier' => ['À qualifier', 'muted'],
    ];

    /** Priorité de prospection (choix unique). */
    public const PRIORITES = [
        'haute' => 'Haute',
        'moyenne' => 'Moyenne',
        'basse' => 'Basse',
    ];

    /** Expérience du yoga du contact (choix unique). */
    public const EXPERIENCES_YOGA = [
        'debutants' => 'Débutants',
        'reguliers' => 'Pratiquants réguliers',
        'avances' => 'Pratiquants avancés',
        'professeurs' => 'Professeurs de yoga',
        'futurs_professeurs' => 'Futurs professeurs de yoga',
    ];

    /**
     * Disciplines enseignées, groupées par catégorie (menu à deux niveaux).
     * La catégorie elle-même est sélectionnable (niveau 1), suivie de ses
     * options (niveau 2). Valeurs stockées telles quelles (libellés).
     *
     * @var array<string, list<string>>
     */
    public const DISCIPLINES = [
        'Yoga traditionnel et lignées' => [
            'Hatha yoga', 'Raja yoga', 'Yoga intégral', 'Yoga Satyananda / Bihar',
            'Yoga Sivananda', 'Yoga Iyengar', 'Viniyoga', 'Kundalini yoga',
        ],
        'Approches posturales' => [
            'Vinyasa yoga', 'Ashtanga vinyasa', 'Yin yoga', 'Yoga restauratif', 'Power yoga',
        ],
        'Pratiques du souffle et de l’attention' => [
            'Pranayama', 'Méditation', 'Yoga nidra', 'Prana nidra', 'Prana Vidya',
            'Mantras et chant', 'Mudras',
        ],
        'Approches adaptées' => [
            'Yogathérapie', 'Yoga prénatal', 'Yoga postnatal', 'Yoga sur chaise', 'Yoga adapté',
        ],
        'Pratiques complémentaires' => [
            'Breathwork', 'Relaxation', 'Sophrologie', 'Qi gong', 'Pratiques sonores et gong',
        ],
        'Autre' => [
            'Autre — à préciser',
        ],
    ];

    /** Origine du contact (choix unique), liste détaillée. */
    public const ORIGINES = [
        'recherche_web' => 'Recherche web',
        'google_maps' => 'Google Maps',
        'annuaire' => 'Annuaire professionnel ou fédération',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'linkedin' => 'LinkedIn',
        'autre_reseau' => 'Autre réseau social',
        'site_formulaire' => 'Site internet ou formulaire',
        'newsletter' => 'Inscription newsletter',
        'seance_decouverte' => 'Séance découverte',
        'atelier_stage' => 'Atelier ou stage',
        'salon_evenement' => 'Salon ou événement',
        'recommandation' => 'Recommandation',
        'partenaire' => 'Partenaire',
        'spontane' => 'Prise de contact spontanée',
        'relation' => 'Relation personnelle ou professionnelle',
        'autre' => 'Autre',
        'inconnue' => 'Origine inconnue',
    ];

    protected $fillable = [
        'type',
        'nom',
        'email',
        'telephone',
        'notes',
        'capacite',
        'tarif',
        'iban',
        'bic',
        'prenom',
        'fonction',
        'entreprise_id',
        'site_web',
        'numero_entreprise',
        'numero_tva',
        'secteur',
        'region',
        'linkedin',
        'instagram',
        'facebook',
        'langues',
        'discipline',
        'discipline_precision',
        'public_precision',
        'formats_proposes',
        'fait_observe',
        'angle_contact',
        'role_commercial',
        'priorite_prospection',
        'interet_exprime',
        'besoin_exprime',
        'url_sources',
        'date_verification',
        'ne_plus_contacter',
        'experience_yoga',
        'origine',
        'origine_precision',
        'url_profil',
        'temperature',
        'categorie_id',
        'adresse_rue',
        'adresse_code_postal',
        'adresse_ville',
        'adresse_pays',
        'encart_entree_id',
        'whatsapp_accord_source',
        'whatsapp_accord_le',
        // Champs « système » volontairement HORS fillable (jamais remplis depuis
        // une entrée utilisateur) : archived_at, newsletter_exporte_le, a_la_une.
        // Ils sont posés explicitement par leurs méthodes dédiées (forceFill).
    ];

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'newsletter_exporte_le' => 'datetime',
            'date_verification' => 'date',
            'ne_plus_contacter' => 'boolean',
            'capacite' => 'integer',
            'a_la_une' => 'boolean',
            'suivi_pause_le' => 'datetime',
            'whatsapp_accord_le' => 'date',
            'whatsapp_stop_le' => 'datetime',
            'desinscrit_le' => 'datetime',
            'desinscription_vue_le' => 'datetime',
            'email_invalide_le' => 'datetime',
            'email_invalide_vue_le' => 'datetime',
            'stop_detecte_le' => 'datetime',
            'newsletter_inscrit_le' => 'datetime',
            'newsletter_desinscrit_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Nouvelle adresse e-mail : on oublie l'alerte « adresse invalide » de l'ancienne.
        static::updating(function (Contact $contact) {
            if ($contact->isDirty('email') && ! $contact->isDirty('email_invalide_le')) {
                $contact->email_invalide_le = null;
                $contact->email_invalide_raison = null;
            }
        });
    }

    // --- Relations -----------------------------------------------------------

    /** Envois faits à la main hors e-mail (WhatsApp, vocal Instagram…), du plus récent au plus ancien. */
    public function envoisManuels(): HasMany
    {
        return $this->hasMany(EnvoiManuel::class)->orderByDesc('envoye_le')->orderByDesc('id');
    }

    /** Ses passages dans les lots de mails de prospection. */
    public function lignesLotProspection(): HasMany
    {
        return $this->hasMany(LigneLotProspection::class);
    }

    /** L'encart (pub, lien, QR code) par lequel ce contact est arrivé. */
    public function encartEntree(): BelongsTo
    {
        return $this->belongsTo(Encart::class, 'encart_entree_id');
    }

    /**
     * Date du dernier message WhatsApp connu de chaque contact : envoi noté à la
     * main, message ouvert dans WhatsApp depuis une page de session (« Message aux
     * inscrits », invitation, suivi, rappel…), ou discussion importée / échange
     * noté sur la fiche (date de fin dans
     * le titre « Échange WhatsApp du … au … »).
     *
     * @param  iterable<int>  $ids
     * @return array<int, array{date: \Illuminate\Support\Carbon, source: string}>
     */
    public static function derniersWhatsapp(iterable $ids): array
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $resultat = [];
        $garder = function (int $id, ?\Illuminate\Support\Carbon $date, string $source) use (&$resultat) {
            if ($date && (! isset($resultat[$id]) || $date->greaterThan($resultat[$id]['date']))) {
                $resultat[$id] = ['date' => $date, 'source' => $source];
            }
        };

        EnvoiManuel::whereIn('contact_id', $ids)->where('canal', 'whatsapp')
            ->selectRaw('contact_id, max(envoye_le) as derniere')->groupBy('contact_id')->get()
            ->each(fn ($l) => $garder((int) $l->contact_id, \Illuminate\Support\Carbon::parse($l->derniere), 'envoi noté'));

        Activite::whereIn('contact_id', $ids)
            ->where(fn ($q) => $q->where('titre', 'like', Activite::TITRE_WHATSAPP.'%')
                ->orWhere('titre', 'like', Activite::TITRE_MESSAGE_WHATSAPP.'%')
                ->orWhere('titre', 'like', '%'.Activite::SUFFIXE_WHATSAPP))
            ->get(['contact_id', 'titre', 'created_at'])
            ->each(fn ($a) => str_starts_with((string) $a->titre, Activite::TITRE_WHATSAPP)
                ? $garder((int) $a->contact_id, self::dateFinEchange((string) $a->titre) ?? $a->created_at, 'discussion WhatsApp')
                : $garder((int) $a->contact_id, $a->created_at, 'message envoyé depuis le CRM : '.$a->titre));

        return $resultat;
    }

    /** Dernière date d'un titre « Échange WhatsApp du 02/11/2026 au 14/11/2026 » (jour/mois/année). */
    private static function dateFinEchange(string $titre): ?\Illuminate\Support\Carbon
    {
        if (! preg_match_all('#(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})#', $titre, $m, PREG_SET_ORDER)) {
            return null;
        }

        [, $jour, $mois, $annee] = end($m);
        $annee = (int) $annee < 100 ? 2000 + (int) $annee : (int) $annee;

        return checkdate((int) $mois, (int) $jour, $annee)
            ? \Illuminate\Support\Carbon::create($annee, (int) $mois, (int) $jour)
            : null;
    }

    /** Ne souhaite plus de messages WhatsApp (ou ne plus être contacté du tout). */
    public function sansWhatsapp(): bool
    {
        return $this->whatsapp_stop_le !== null || (bool) $this->ne_plus_contacter;
    }

    /** L'entreprise à laquelle cette personne est rattachée. */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'entreprise_id');
    }

    /** Les personnes rattachées à cette entreprise (EF-08). */
    public function personnes(): HasMany
    {
        return $this->hasMany(Contact::class, 'entreprise_id');
    }

    /** Les étiquettes associées à ce contact (EF-11). */
    public function etiquettes(): BelongsToMany
    {
        return $this->belongsToMany(Etiquette::class);
    }

    /** Les opportunités liées à ce contact (module Pipeline). */
    public function opportunites(): HasMany
    {
        return $this->hasMany(Opportunite::class);
    }

    /** Les activités liées à ce contact (module Activités). */
    public function activites(): HasMany
    {
        return $this->hasMany(Activite::class);
    }

    /** Les e-mails synchronisés avec ce contact (assistant). */
    public function emails(): HasMany
    {
        return $this->hasMany(Email::class);
    }

    /**
     * Ajoute aux requêtes de contacts la date du dernier mail envoyé : mail lu
     * dans le dossier « Envoyés », ou envoi noté dans le CRM (« C'est envoyé »,
     * mail de prospection marqué fait).
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeAvecDernierEnvoi(Builder $query): void
    {
        $query->withMax(['emails as dernier_mail_sortant' => fn ($q) => $q->where('direction', Email::DIRECTION_SORTANT)], 'date_email')
            ->withMax(['activites as dernier_envoi_note' => fn ($q) => $q->whereNotNull('terminee_at')
                ->where(fn ($a) => $a->where('type', Activite::TYPE_EMAIL)
                    ->orWhere('titre', 'like', 'Envoyer le mail de prospection%'))], 'terminee_at');
    }

    /**
     * Contacts à qui un mail a déjà été envoyé ($envoye = true), ou jamais ($envoye = false).
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeDejaEcrit(Builder $query, bool $envoye = true): void
    {
        $mail = fn ($q) => $q->where('direction', Email::DIRECTION_SORTANT);
        $note = fn ($q) => $q->whereNotNull('terminee_at')
            ->where(fn ($a) => $a->where('type', Activite::TYPE_EMAIL)->orWhere('titre', 'like', 'Envoyer le mail de prospection%'));

        $envoye
            ? $query->where(fn ($q) => $q->whereHas('emails', $mail)->orWhereHas('activites', $note))
            : $query->whereDoesntHave('emails', $mail)->whereDoesntHave('activites', $note);
    }

    /**
     * Contacts selon la date du DERNIER mail envoyé : au moins un envoi depuis
     * $depuis (ou n'importe quand si null), et aucun envoi depuis $rienDepuis.
     * Ex. « entre 30 et 60 jours » = un envoi depuis 60 jours, aucun depuis 30.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeDernierEnvoiEntre(Builder $query, ?\Illuminate\Support\Carbon $depuis, ?\Illuminate\Support\Carbon $rienDepuis): void
    {
        $envoiDepuis = function ($q, ?\Illuminate\Support\Carbon $date) {
            $q->where(fn ($e) => $e
                ->whereHas('emails', fn ($m) => $m->where('direction', Email::DIRECTION_SORTANT)
                    ->when($date, fn ($d) => $d->where('date_email', '>=', $date)))
                ->orWhereHas('activites', fn ($a) => $a->whereNotNull('terminee_at')
                    ->where(fn ($t) => $t->where('type', Activite::TYPE_EMAIL)->orWhere('titre', 'like', 'Envoyer le mail de prospection%'))
                    ->when($date, fn ($d) => $d->where('terminee_at', '>=', $date))));
        };

        $envoiDepuis($query, $depuis);

        if ($rienDepuis) {
            $query->whereNot(fn ($q) => $envoiDepuis($q, $rienDepuis));
        }
    }

    /** Dates calculées par dernierEnvoi() quand la requête ne les a pas chargées (hors attributs : jamais enregistrées). */
    private ?array $dernierEnvoiCalcule = null;

    /** Date du dernier mail envoyé à ce contact (null s'il n'y en a pas). */
    public function dernierEnvoi(): ?\Illuminate\Support\Carbon
    {
        if (array_key_exists('dernier_mail_sortant', $this->attributes)) {
            $sources = [$this->attributes['dernier_mail_sortant'] ?? null, $this->attributes['dernier_envoi_note'] ?? null];
        } else {
            $sources = $this->dernierEnvoiCalcule ??= [
                $this->emails()->where('direction', Email::DIRECTION_SORTANT)->max('date_email'),
                $this->activites()->whereNotNull('terminee_at')
                    ->where(fn ($a) => $a->where('type', Activite::TYPE_EMAIL)->orWhere('titre', 'like', 'Envoyer le mail de prospection%'))
                    ->max('terminee_at'),
            ];
        }

        $dates = array_filter($sources);

        return $dates ? \Illuminate\Support\Carbon::parse(max(array_map(fn ($d) => (string) $d, $dates))) : null;
    }

    /** Adresses e-mail secondaires (l'adresse principale est contacts.email). */
    public function adressesEmail(): HasMany
    {
        return $this->hasMany(AdresseEmail::class);
    }

    /**
     * Toutes les adresses e-mail du contact : la principale puis les secondaires,
     * nettoyées et dédoublonnées (insensible à la casse).
     *
     * @return list<string>
     */
    public function toutesAdressesEmail(): array
    {
        return collect([$this->email])
            ->merge($this->adressesEmail->pluck('adresse'))
            ->map(fn ($a) => trim((string) $a))
            ->filter(fn ($a) => $a !== '')
            ->unique(fn ($a) => mb_strtolower($a))
            ->values()
            ->all();
    }

    /** Les analyses de l'assistant pour ce contact. */
    public function analyses(): HasMany
    {
        return $this->hasMany(Analyse::class);
    }

    /** La catégorie (et donc le pôle) de ce contact. */
    /**
     * Adresse web à examiner : le champ « Site web », sinon le « Compte / lien »
     * de l'origine s'il ressemble à une adresse (ex. facebook.com/son-compte).
     */
    public function adresseSite(): ?string
    {
        if (filled($this->site_web)) {
            return trim($this->site_web);
        }

        $lien = trim((string) $this->url_profil);

        return $lien !== '' && preg_match('#^(https?://)?[\w-]+(\.[\w-]+)+(/\S*)?$#i', $lien) ? $lien : null;
    }

    /**
     * Où laisser un message vocal à ce contact : Instagram, LinkedIn et/ou
     * WhatsApp (s'il a un numéro). Nom du canal => lien à ouvrir (ou null si le
     * profil est noté sans adresse exploitable).
     *
     * @return array<string, ?string>
     */
    public function canauxVocal(): array
    {
        $canaux = [];

        $insta = trim((string) $this->instagram);
        if ($insta !== '') {
            $canaux['Instagram'] = preg_match('#instagram\.com/#i', $insta)
                ? (str_starts_with($insta, 'http') ? $insta : 'https://'.$insta)
                : (preg_match('/^@?([\w.]+)$/u', $insta, $m) ? 'https://instagram.com/'.$m[1] : null);
        }

        $linkedin = trim((string) $this->linkedin);
        if ($linkedin !== '') {
            $canaux['LinkedIn'] = preg_match('#linkedin\.com/#i', $linkedin)
                ? (str_starts_with($linkedin, 'http') ? $linkedin : 'https://'.$linkedin)
                : null;
        }

        if ($numero = $this->numeroWhatsapp()) {
            $canaux['WhatsApp'] = 'https://wa.me/'.$numero;
        }

        return $canaux;
    }

    /**
     * Nom sans le prénom répété au début : un fichier qui met le nom complet dans
     * « nom » (« Shane Phillips ») et le prénom à part (« Shane ») donnait
     * « Shane Shane Phillips ». Le nom devient « Phillips ».
     */
    public static function nomSansPrenom(?string $prenom, ?string $nom): ?string
    {
        $prenom = trim((string) $prenom);
        $nom = trim((string) $nom);
        if ($prenom === '' || $nom === '') {
            return $nom === '' ? null : $nom;
        }

        if (preg_match('/^'.preg_quote($prenom, '/').'[\s,]+(.+)$/iu', $nom, $m)) {
            return trim($m[1]);
        }

        return $nom;
    }

    /**
     * Clé de comparaison des noms pour repérer les doublons : prénom + nom, sans
     * accents ni majuscules, et sans le prénom répété dans le nom.
     */
    public static function cleNom(?string $prenom, ?string $nom): string
    {
        $nom = (string) self::nomSansPrenom($prenom, $nom);
        $cle = trim((string) $prenom).'|'.$nom;

        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(\Illuminate\Support\Str::ascii($cle))));
    }

    /**
     * Pourquoi la fiche n'apparaît pas dans le carnet par défaut : « archivé »,
     * ou le nom de sa catégorie / étiquette masquée (ex. « dormant »). Null sinon.
     */
    public function etatMasque(): ?string
    {
        if ($this->archived_at !== null) {
            return 'archivé';
        }
        if ($this->categorie?->masquer_par_defaut) {
            return mb_strtolower($this->categorie->nom);
        }
        $etiquette = $this->etiquettes->firstWhere('masquer_par_defaut', true);

        return $etiquette ? mb_strtolower($etiquette->nom) : null;
    }

    /**
     * Index de tout le carnet (dormants et archivés compris) par clé de nom.
     *
     * @return array<string, Contact>
     */
    public static function indexParNom(): array
    {
        $index = [];
        self::query()->with(['categorie', 'etiquettes'])
            ->get(['id', 'prenom', 'nom', 'type', 'email', 'archived_at', 'categorie_id'])
            ->each(function (Contact $c) use (&$index) {
                $cle = self::cleNom($c->prenom, $c->nom);
                if ($cle !== '|' && ! isset($index[$cle])) {
                    $index[$cle] = $c;
                }
            });

        return $index;
    }

    // --- Adresse e-mail invalide ---------------------------------------------

    /**
     * Marque l'adresse e-mail comme invalide (avis de non-remise, domaine
     * inexistant) : elle apparaît dans l'Assistant jusqu'au « Vu ».
     */
    public function marquerEmailInvalide(string $raison): bool
    {
        if ($this->email_invalide_le !== null) {
            return false;
        }

        $this->forceFill([
            'email_invalide_le' => now(),
            'email_invalide_raison' => mb_substr($raison, 0, 255),
            'email_invalide_vue_le' => null,
        ])->saveQuietly();

        Activite::create([
            'titre' => 'Adresse e-mail invalide : '.$this->email,
            'type' => Activite::TYPE_NOTE,
            'contact_id' => $this->id,
            'terminee_at' => now(),
            'notes' => $raison,
        ]);

        return true;
    }

    public function emailInvalide(): bool
    {
        return $this->email_invalide_le !== null;
    }

    // --- Désinscription (lien au bas des mails) --------------------------------

    /** Lien personnel de désinscription (page publique avec confirmation). */
    public function lienDesinscription(): string
    {
        if (blank($this->desinscription_jeton)) {
            $this->forceFill(['desinscription_jeton' => \Illuminate\Support\Str::random(32)])->saveQuietly();
        }

        return route('desinscription', $this->desinscription_jeton);
    }

    /**
     * Pied ajouté au bas des mails de prospection et de relance : l'invitation à
     * la newsletter (si la personne n'y est pas abonnée), puis la désinscription.
     */
    public function piedDesinscription(): string
    {
        $newsletter = $this->abonneNewsletter() || $this->newsletter_desinscrit_le !== null ? ''
            : "\nEnvie de recevoir les nouveautés et des tips ? [S'inscrire à la newsletter](".$this->lienInscriptionNewsletter().')';

        return "\n\n—".$newsletter."\nVous ne souhaitez plus recevoir mes messages ? [Se désinscrire](".$this->lienDesinscription().')';
    }

    // --- Newsletter -----------------------------------------------------------

    public function abonneNewsletter(): bool
    {
        return $this->newsletter_inscrit_le !== null && $this->newsletter_desinscrit_le === null;
    }

    public function scopeAbonnesNewsletter(Builder $query): void
    {
        $query->whereNotNull('newsletter_inscrit_le')->whereNull('newsletter_desinscrit_le');
    }

    /** Lien personnel « S'inscrire à la newsletter » (page publique, confirmation en un clic). */
    public function lienInscriptionNewsletter(): string
    {
        $this->lienDesinscription(); // crée le jeton personnel s'il n'existe pas

        return route('newsletter.inscription', $this->desinscription_jeton);
    }

    /** Abonne à la newsletter (une désinscription antérieure est levée : c'est une nouvelle demande). */
    public function inscrireNewsletter(string $source): bool
    {
        if ($this->abonneNewsletter()) {
            return false;
        }

        $this->forceFill([
            'newsletter_inscrit_le' => now(),
            'newsletter_source' => mb_substr($source, 0, 255),
            'newsletter_desinscrit_le' => null,
        ])->save();

        Activite::create([
            'titre' => 'Inscription à la newsletter',
            'type' => Activite::TYPE_NOTE,
            'contact_id' => $this->id,
            'terminee_at' => now(),
            'notes' => 'Source : '.$source.'.',
        ]);

        return true;
    }

    public function desinscrireNewsletter(string $source = 'désinscription'): void
    {
        if (! $this->abonneNewsletter()) {
            return;
        }

        $this->forceFill(['newsletter_desinscrit_le' => now()])->save();

        Activite::create([
            'titre' => 'Désinscription de la newsletter',
            'type' => Activite::TYPE_NOTE,
            'contact_id' => $this->id,
            'terminee_at' => now(),
            'notes' => 'Source : '.$source.'. « Ne plus contacter » n’est pas coché pour autant.',
        ]);
    }

    /** Ajoute le pied de désinscription à un mail, s'il n'y est pas déjà. */
    public function avecDesinscription(string $corps): string
    {
        return str_contains($corps, '/desinscription/') ? $corps : rtrim($corps).$this->piedDesinscription();
    }

    /** La personne a confirmé sa désinscription : « Ne plus contacter ». */
    public function desinscrire(): void
    {
        if ($this->desinscrit_le !== null) {
            return;
        }

        $this->forceFill(['ne_plus_contacter' => true, 'desinscrit_le' => now(), 'desinscription_vue_le' => null])->save();

        Activite::create([
            'titre' => 'Désinscription via le lien du mail',
            'type' => Activite::TYPE_NOTE,
            'contact_id' => $this->id,
            'terminee_at' => now(),
            'notes' => 'La personne a confirmé ne plus vouloir recevoir de messages. « Ne plus contacter » a été coché automatiquement.',
        ]);
    }

    /**
     * Réponse « STOP » repérée dans un mail reçu : à confirmer dans l'Assistant
     * (rien n'est coché tant que Laurence n'a pas confirmé).
     */
    public function signalerStop(string $extrait): bool
    {
        if ($this->ne_plus_contacter || $this->stop_detecte_le !== null) {
            return false;
        }

        $this->forceFill(['stop_detecte_le' => now(), 'stop_extrait' => mb_substr($extrait, 0, 255)])->saveQuietly();

        return true;
    }

    /** Laurence confirme la demande « STOP » : « Ne plus contacter ». */
    public function confirmerStop(): void
    {
        $extrait = (string) $this->stop_extrait;
        $this->forceFill([
            'ne_plus_contacter' => true,
            'desinscrit_le' => $this->desinscrit_le ?? now(),
            'desinscription_vue_le' => now(),
            'stop_detecte_le' => null,
            'stop_extrait' => null,
        ])->save();

        Activite::create([
            'titre' => 'Désinscription demandée par mail',
            'type' => Activite::TYPE_NOTE,
            'contact_id' => $this->id,
            'terminee_at' => now(),
            'notes' => 'Réponse reçue : « '.$extrait.' ». « Ne plus contacter » a été coché.',
        ]);
    }

    /** Fausse alerte : la réponse ne demandait pas de désinscription. */
    public function ignorerStop(): void
    {
        $this->forceFill(['stop_detecte_le' => null, 'stop_extrait' => null])->saveQuietly();
    }

    // --- Telegram (brique 018) -----------------------------------------------

    public function messagesTelegram(): HasMany
    {
        return $this->hasMany(MessageTelegram::class)->orderBy('id');
    }

    public function telegramRelie(): bool
    {
        return filled($this->telegram_id);
    }

    /**
     * Lien personnel vers le robot : quand le contact l'ouvre, son compte Telegram
     * est relié à sa fiche. Null tant que le robot n'est pas connecté.
     */
    public function lienTelegram(): ?string
    {
        $robot = Parametre::instance()->telegram_robot;
        if (blank($robot) || ! $this->exists) {
            return null;
        }

        if (blank($this->telegram_jeton_lien)) {
            $this->forceFill(['telegram_jeton_lien' => \Illuminate\Support\Str::random(24)])->saveQuietly();
        }

        return 'https://t.me/'.$robot.'?start='.$this->telegram_jeton_lien;
    }

    /** Dernier examen de son site web (radar de prospection). */
    public function radarSite(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(RadarSite::class);
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    /** Les inscriptions de ce contact à des séances (sessions). */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    // --- Scopes --------------------------------------------------------------

    /** Filtre les contacts de type « personne ». @param  Builder<Contact>  $query */
    public function scopeTypePersonne(Builder $query): void
    {
        $query->where('type', self::TYPE_PERSONNE);
    }

    /** Filtre les contacts de type « entreprise ». @param  Builder<Contact>  $query */
    public function scopeTypeEntreprise(Builder $query): void
    {
        $query->where('type', self::TYPE_ENTREPRISE);
    }

    /** Contacts actifs (non archivés). @param  Builder<Contact>  $query */
    public function scopeActifs(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Contacts archivés. @param  Builder<Contact>  $query */
    public function scopeArchives(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    /** Leads : contacts ayant une température. @param  Builder<Contact>  $query */
    public function scopeLeads(Builder $query): void
    {
        $query->whereNotNull('temperature');
    }

    /** Contacts « à la une » (mis en avant). @param  Builder<Contact>  $query */
    public function scopeALaUne(Builder $query): void
    {
        $query->where('a_la_une', true);
    }

    /**
     * Recherche insensible à la casse sur nom, prénom, email, téléphone (EF-09).
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeRecherche(Builder $query, ?string $terme): void
    {
        $terme = trim((string) $terme);

        if ($terme === '') {
            return;
        }

        $motif = '%'.$terme.'%';

        $query->where(function (Builder $q) use ($motif) {
            $q->where('nom', 'like', $motif)
                ->orWhere('prenom', 'like', $motif)
                ->orWhere('email', 'like', $motif)
                ->orWhere('telephone', 'like', $motif);
        });
    }

    // --- Aides ---------------------------------------------------------------

    public function estEntreprise(): bool
    {
        return $this->type === self::TYPE_ENTREPRISE;
    }

    public function estPersonne(): bool
    {
        return $this->type === self::TYPE_PERSONNE;
    }

    public function estArchive(): bool
    {
        return $this->archived_at !== null;
    }

    public function estLead(): bool
    {
        return $this->temperature !== null;
    }

    /** Libellé et couleur de la température (ou null). */
    public function temperatureInfo(): ?array
    {
        return $this->temperature ? (self::TEMPERATURES[$this->temperature] ?? null) : null;
    }

    /**
     * Lien cliquable vers le compte/profil (ou null). Préfixe https:// si l'on a
     * collé un domaine sans protocole ; renvoie null pour un simple pseudo.
     */
    public function urlProfilHref(): ?string
    {
        $valeur = trim((string) $this->url_profil);

        if ($valeur === '') {
            return null;
        }

        if (str_starts_with($valeur, 'http://') || str_starts_with($valeur, 'https://')) {
            return $valeur;
        }

        return str_contains($valeur, '.') ? 'https://'.$valeur : null;
    }

    public function archiver(): void
    {
        $this->forceFill(['archived_at' => now()])->save();
    }

    public function desarchiver(): void
    {
        $this->forceFill(['archived_at' => null])->save();
    }

    /**
     * Numéro au format attendu par WhatsApp (chiffres, avec indicatif pays), ou null
     * si le téléphone est absent ou inexploitable. Un numéro national commençant
     * par 0 reçoit l'indicatif du pays de la fiche (Belgique par défaut, France).
     */
    public function numeroWhatsapp(): ?string
    {
        $brut = trim((string) $this->telephone);
        if ($brut === '') {
            return null;
        }

        $international = str_starts_with($brut, '+') || str_starts_with($brut, '00');
        $chiffres = preg_replace('/\D+/', '', $brut) ?? '';

        if ($international) {
            $chiffres = str_starts_with($brut, '00') ? substr($chiffres, 2) : $chiffres;
            // « +32 (0)470… » : le 0 entre parenthèses ne se compose pas.
            $chiffres = preg_replace('/^(32|33)0/', '$1', $chiffres) ?? $chiffres;
        } elseif (str_starts_with($chiffres, '0')) {
            $pays = mb_strtoupper(trim((string) $this->adresse_pays));
            $indicatif = in_array($pays, ['FR', 'FRANCE'], true) ? '33' : '32';
            $chiffres = $indicatif.substr($chiffres, 1);
        } else {
            return null;
        }

        return strlen($chiffres) >= 9 ? $chiffres : null;
    }

    /**
     * « Conversation terminée » : le contact sort des listes « réponse due » et
     * « à relancer ». Le suivi reprend seul au prochain e-mail échangé (voir Email).
     */
    public function mettreSuiviEnPause(): void
    {
        $this->forceFill(['suivi_pause_le' => now()])->save();
    }

    public function reprendreSuivi(): void
    {
        $this->forceFill(['suivi_pause_le' => null])->save();
    }

    public function suiviEnPause(): bool
    {
        return $this->suivi_pause_le !== null;
    }

    /** Nom d'affichage : « Prénom Nom » pour une personne, la raison sociale sinon. */
    public function nomComplet(): string
    {
        if ($this->estPersonne() && filled($this->prenom)) {
            return trim($this->prenom.' '.$this->nom);
        }

        return $this->nom;
    }

    /** Clé de tri alphabétique sur le nom tel qu'il est affiché (sans accents ni majuscules). */
    public function cleTri(): string
    {
        return \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($this->nomComplet()));
    }

    /**
     * Toutes les valeurs de discipline reconnues (catégories + options),
     * pour savoir si une valeur saisie auparavant est « hors liste ».
     *
     * @return list<string>
     */
    public static function disciplinesConnues(): array
    {
        $valeurs = [];
        foreach (self::DISCIPLINES as $categorie => $options) {
            $valeurs[] = $categorie;
            foreach ($options as $option) {
                $valeurs[] = $option;
            }
        }

        return $valeurs;
    }

    /** Libellé lisible de l'expérience du yoga (ou null). */
    public function libelleExperienceYoga(): ?string
    {
        return filled($this->experience_yoga)
            ? (self::EXPERIENCES_YOGA[$this->experience_yoga] ?? $this->experience_yoga)
            : null;
    }

    /** Libellé lisible de la priorité de prospection (ou null). */
    public function libellePriorite(): ?string
    {
        return filled($this->priorite_prospection)
            ? (self::PRIORITES[$this->priorite_prospection] ?? $this->priorite_prospection)
            : null;
    }

    /** Libellé lisible de l'origine du contact (ou null). */
    public function libelleOrigine(): ?string
    {
        return filled($this->origine)
            ? (self::ORIGINES[$this->origine] ?? $this->origine)
            : null;
    }

    /** Initiales pour l'avatar (2 lettres). */
    public function initiales(): string
    {
        if ($this->estPersonne() && filled($this->prenom)) {
            return mb_strtoupper(mb_substr($this->prenom, 0, 1).mb_substr($this->nom, 0, 1));
        }

        $mots = preg_split('/\s+/', trim($this->nom)) ?: [];
        if (count($mots) >= 2) {
            return mb_strtoupper(mb_substr($mots[0], 0, 1).mb_substr($mots[1], 0, 1));
        }

        return mb_strtoupper(mb_substr($this->nom, 0, 2));
    }

    /** Couleur d'avatar dérivée du nom (assortie à la charte) : indigo, mauve, slate ou sand. */
    public function couleurAvatar(): string
    {
        $palette = ['indigo', 'mauve', 'slate', 'sand'];

        return $palette[crc32($this->nomComplet()) % count($palette)];
    }
}
