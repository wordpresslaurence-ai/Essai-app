<?php

namespace App\Livewire\Contacts;

use App\Models\Categorie;
use App\Models\Contact;
use App\Models\Etiquette;
use App\Rules\NumeroEntrepriseBe;
use App\Rules\NumeroTvaBe;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class ImportCsv extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $fichier = null;

    /** Étape courante : upload, mapping, termine. */
    public string $etape = 'upload';

    /** En-têtes détectés dans le CSV. @var array<int, string> */
    public array $entetes = [];

    /** Correspondance colonne CSV (index) -> champ contact. @var array<int, string> */
    public array $mapping = [];

    /** Rapport final après import. @var array<string, mixed> */
    public array $rapport = [];

    /** Champs du contact que l'on peut mapper. */
    public function champsDisponibles(): array
    {
        // Ordre aligné sur un export Odoo (Nom, E-mail, Téléphone, Rue, Ville,
        // Pays…), puis les champs complémentaires, et les Étiquettes en dernier.
        return [
            'nom' => 'Nom / Raison sociale',
            'email' => 'E-mail',
            'telephone' => 'Téléphone',
            'adresse_rue' => 'Rue',
            'adresse_code_postal' => 'Code postal',
            'adresse_ville' => 'Ville',
            'region' => 'Région',
            'adresse_pays' => 'Pays',
            'type' => 'Type (personne/entreprise)',
            'prenom' => 'Prénom',
            'fonction' => 'Fonction',
            'numero_entreprise' => "N° d'entreprise (BCE)",
            'numero_tva' => 'N° de TVA',
            'site_web' => 'Site web',
            'linkedin' => 'LinkedIn',
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'langues' => 'Langues de communication',
            'secteur' => 'Secteur',
            'url_profil' => 'Compte / lien',
            'categorie' => 'Catégorie (nom)',
            'temperature' => 'Température',
            'origine' => 'Origine du contact',
            'origine_precision' => 'Précisions sur l’origine',
            'url_sources' => 'URL des sources',
            'date_verification' => 'Date de vérification',
            'discipline' => 'Discipline enseignée',
            'discipline_precision' => 'Précisions sur les disciplines',
            'experience_yoga' => 'Expérience du yoga (public)',
            'public_precision' => 'Précisions sur le public',
            'formats_proposes' => 'Formats proposés',
            'fait_observe' => 'Fait observé',
            'angle_contact' => 'Angle de premier contact',
            'role_commercial' => 'Rôle commercial envisagé',
            'priorite_prospection' => 'Priorité de prospection',
            'interet_exprime' => 'Intérêt exprimé',
            'besoin_exprime' => 'Besoin exprimé',
            'ne_plus_contacter' => 'Ne plus contacter (oui/non)',
            'capacite' => 'Capacité (personnes)',
            'tarif' => 'Tarif de location',
            'notes' => 'Notes',
            'etiquettes' => 'Étiquettes (séparées par , ou |)',
        ];
    }

    /** À la sélection du fichier : on lit les en-têtes et on pré-remplit le mapping. */
    public function updatedFichier(): void
    {
        $this->validate([
            'fichier' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $lignes = $this->lireLignes();
        $this->entetes = $lignes[0] ?? [];

        // Devine la correspondance en comparant le nom de colonne aux champs.
        $this->mapping = [];
        foreach ($this->entetes as $i => $entete) {
            $this->mapping[$i] = $this->devinerChamp($entete);
        }

        $this->etape = 'mapping';
    }

    /** Devine le champ cible à partir du libellé de colonne. */
    protected function devinerChamp(string $entete): string
    {
        $e = mb_strtolower(trim($entete));

        // En-tête identique à une clé de champ (cas du modèle téléchargé) : direct.
        if (array_key_exists($e, $this->champsDisponibles())) {
            return $e;
        }

        return match (true) {
            $e === 'type' || str_contains($e, 'type de') || str_contains($e, 'is_company') => 'type',
            str_contains($e, 'prénom') || str_contains($e, 'prenom') || str_contains($e, 'first') => 'prenom',
            str_contains($e, 'raison') || $e === 'nom' || str_contains($e, 'name') || str_contains($e, 'société') || str_contains($e, 'societe') || str_contains($e, 'display_name') => 'nom',
            str_contains($e, 'fonction') || str_contains($e, 'poste') || str_contains($e, 'title') || str_contains($e, 'position') || str_contains($e, 'job') => 'fonction',
            str_contains($e, 'mail') => 'email',
            str_contains($e, 'mobile') || str_contains($e, 'tel') || str_contains($e, 'phone') || str_contains($e, 'gsm') => 'telephone',
            str_contains($e, 'tva') || str_contains($e, 'vat') => 'numero_tva',
            str_contains($e, 'bce') || str_contains($e, 'kbo') || str_contains($e, 'company_registry') || str_contains($e, "n° d'entreprise") => 'numero_entreprise',
            str_contains($e, 'linkedin') => 'linkedin',
            str_contains($e, 'instagram') || str_contains($e, 'insta') => 'instagram',
            str_contains($e, 'facebook') => 'facebook',
            str_contains($e, 'profil') || str_contains($e, 'compte') => 'url_profil',
            str_contains($e, 'web') || str_contains($e, 'site') => 'site_web',
            str_contains($e, 'langue') || str_contains($e, 'language') || str_contains($e, 'lang') => 'langues',
            str_contains($e, 'secteur') || str_contains($e, 'industry') => 'secteur',
            str_contains($e, 'rue') || str_contains($e, 'street') || str_contains($e, 'adresse') => 'adresse_rue',
            str_contains($e, 'postal') || $e === 'cp' || str_contains($e, 'zip') => 'adresse_code_postal',
            str_contains($e, 'ville') || str_contains($e, 'city') => 'adresse_ville',
            str_contains($e, 'région') || str_contains($e, 'region') || str_contains($e, 'province') || str_contains($e, 'state') => 'region',
            str_contains($e, 'pays') || str_contains($e, 'country') => 'adresse_pays',
            str_contains($e, 'disciplines') && (str_contains($e, 'précis') || str_contains($e, 'precis')) => 'discipline_precision',
            str_contains($e, 'public') && (str_contains($e, 'précis') || str_contains($e, 'precis')) => 'public_precision',
            str_contains($e, 'précision') || str_contains($e, 'precision') => 'origine_precision',
            str_contains($e, 'origine') || str_contains($e, 'origin') || $e === 'source' => 'origine',
            str_contains($e, 'url') && str_contains($e, 'source') => 'url_sources',
            str_contains($e, 'vérif') || str_contains($e, 'verif') => 'date_verification',
            str_contains($e, 'températ') || str_contains($e, 'temperat') => 'temperature',
            str_contains($e, 'discipline') => 'discipline',
            str_contains($e, 'public') || str_contains($e, 'expérience') || str_contains($e, 'experience') || str_contains($e, 'niveau') => 'experience_yoga',
            str_contains($e, 'format') => 'formats_proposes',
            str_contains($e, 'observ') => 'fait_observe',
            str_contains($e, 'angle') => 'angle_contact',
            str_contains($e, 'rôle') || str_contains($e, 'role') => 'role_commercial',
            str_contains($e, 'priorité') || str_contains($e, 'priorite') || str_contains($e, 'priority') => 'priorite_prospection',
            str_contains($e, 'intérêt') || str_contains($e, 'interet') || str_contains($e, 'interest') => 'interet_exprime',
            str_contains($e, 'besoin') || str_contains($e, 'need') => 'besoin_exprime',
            str_contains($e, 'ne plus contacter') || str_contains($e, 'opt-out') || str_contains($e, 'opt out') || str_contains($e, 'do not') || str_contains($e, 'blacklist') => 'ne_plus_contacter',
            str_contains($e, 'catégor') || str_contains($e, 'categor') => 'categorie',
            str_contains($e, 'étiquet') || str_contains($e, 'etiquet') || str_contains($e, 'tag') => 'etiquettes',
            str_contains($e, 'note') || str_contains($e, 'comment') => 'notes',
            default => '',
        };
    }

    /**
     * Lit toutes les lignes du CSV (en-tête inclus), en gérant le séparateur , ou ;.
     *
     * @return array<int, array<int, string>>
     */
    protected function lireLignes(): array
    {
        if (! $this->fichier) {
            return [];
        }

        $chemin = $this->fichier->getRealPath();
        $contenu = file_get_contents($chemin);

        // Détection simple du séparateur sur la première ligne.
        $premiereLigne = strtok($contenu, "\n");
        $separateur = substr_count($premiereLigne, ';') > substr_count($premiereLigne, ',') ? ';' : ',';

        $lignes = [];
        if (($h = fopen($chemin, 'r')) !== false) {
            while (($donnees = fgetcsv($h, 0, $separateur)) !== false) {
                $lignes[] = array_map(fn ($v) => trim((string) $v), $donnees);
            }
            fclose($h);
        }

        return $lignes;
    }

    /**
     * Transforme une ligne de données en tableau de champs selon le mapping.
     *
     * @param  array<int, string>  $ligne
     * @return array<string, string>
     */
    protected function mapperLigne(array $ligne): array
    {
        $donnees = [];
        foreach ($this->mapping as $i => $champ) {
            if ($champ !== '' && isset($ligne[$i]) && $ligne[$i] !== '') {
                $donnees[$champ] = $ligne[$i];
            }
        }

        return $donnees;
    }

    /** Normalise le type éventuel ('entreprise' si le libellé y ressemble). */
    protected function normaliserType(array $donnees): array
    {
        $type = mb_strtolower($donnees['type'] ?? '');
        // Odoo exporte is_company = True/1 pour une société.
        $estEntreprise = str_contains($type, 'entrep') || str_contains($type, 'company')
            || str_contains($type, 'société') || str_contains($type, 'societe')
            || $type === 'true' || $type === '1' || $type === 'vrai' || $type === 'oui';

        $donnees['type'] = $estEntreprise ? Contact::TYPE_ENTREPRISE : Contact::TYPE_PERSONNE;

        return $donnees;
    }

    /**
     * Normalise les valeurs à liste fermée (température, origine, expérience) :
     * accepte la clé OU le libellé (ex. « Instagram », « Professeurs de yoga »)
     * et stocke la clé interne ; une valeur inconnue est simplement ignorée.
     */
    protected function normaliserValeurs(array $donnees): array
    {
        $donnees = $this->normaliserType($donnees);

        // « Shane » + « Shane Phillips » : le prénom n'est pas répété dans le nom.
        if (isset($donnees['nom']) && filled($donnees['prenom'] ?? null)) {
            $donnees['nom'] = Contact::nomSansPrenom($donnees['prenom'], $donnees['nom']);
        }

        $listes = [
            'temperature' => $this->libellesTemperatures(),
            'origine' => Contact::ORIGINES,
            'experience_yoga' => Contact::EXPERIENCES_YOGA,
            'priorite_prospection' => Contact::PRIORITES,
        ];

        foreach ($listes as $champ => $map) {
            if (isset($donnees[$champ])) {
                $cle = $this->cleCorrespondante($donnees[$champ], $map);
                if ($cle === null) {
                    unset($donnees[$champ]); // valeur hors liste : on n'enregistre rien
                } else {
                    $donnees[$champ] = $cle;
                }
            }
        }

        // « Ne plus contacter » : oui/non, true/false, 1/0, x, vrai/faux…
        if (isset($donnees['ne_plus_contacter'])) {
            $donnees['ne_plus_contacter'] = $this->versBooleen($donnees['ne_plus_contacter']);
        }

        // Date de vérification : on ne garde qu'une date lisible, sinon on ignore.
        if (isset($donnees['date_verification'])) {
            $date = $this->versDate($donnees['date_verification']);
            if ($date === null) {
                unset($donnees['date_verification']);
            } else {
                $donnees['date_verification'] = $date;
            }
        }

        return $donnees;
    }

    /** Interprète une valeur « oui/non » tolérante en booléen. */
    protected function versBooleen(string $valeur): bool
    {
        $v = mb_strtolower(trim($valeur));

        return in_array($v, ['1', 'oui', 'yes', 'true', 'vrai', 'x', 'y', 'o'], true);
    }

    /** Normalise une date (formats FR/ISO) en AAAA-MM-JJ, ou null si illisible. */
    protected function versDate(string $valeur): ?string
    {
        $valeur = trim($valeur);
        if ($valeur === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $format) {
            $date = \DateTime::createFromFormat($format, $valeur);
            if ($date instanceof \DateTime) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** Clé d'une liste dont la valeur correspond à la clé ou au libellé (sinon null). */
    protected function cleCorrespondante(string $valeur, array $map): ?string
    {
        $v = mb_strtolower(trim($valeur));
        if ($v === '') {
            return null;
        }

        foreach ($map as $cle => $libelle) {
            if ($v === mb_strtolower((string) $cle) || $v === mb_strtolower((string) $libelle)) {
                return (string) $cle;
            }
        }

        return null;
    }

    /** Map clé => libellé des températures. @return array<string, string> */
    protected function libellesTemperatures(): array
    {
        return array_map(fn ($t) => $t[0], Contact::TEMPERATURES);
    }

    /**
     * Sépare les champs relationnels (catégorie par nom, étiquettes) des
     * colonnes directes, et renvoie [colonnes, nom catégorie, noms étiquettes].
     *
     * @return array{0: array<string, string>, 1: ?string, 2: list<string>}
     */
    protected function extraireRelations(array $donnees): array
    {
        $categorieNom = $donnees['categorie'] ?? null;
        unset($donnees['categorie']);

        $etiquettes = [];
        if (filled($donnees['etiquettes'] ?? null)) {
            foreach (preg_split('/[;,|]/', (string) $donnees['etiquettes']) as $nom) {
                $nom = trim($nom);
                if ($nom !== '') {
                    $etiquettes[] = $nom;
                }
            }
        }
        unset($donnees['etiquettes']);

        return [$donnees, filled($categorieNom) ? trim((string) $categorieNom) : null, $etiquettes];
    }

    protected function reglesLigne(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'numero_entreprise' => ['nullable', new NumeroEntrepriseBe],
            'numero_tva' => ['nullable', new NumeroTvaBe],
        ];
    }

    /**
     * Prévisualisation : compte les lignes valides / en erreur / doublons (EF-19).
     *
     * @return array<string, mixed>
     */
    public function apercu(): array
    {
        $lignes = $this->lireLignes();
        $donneesLignes = array_slice($lignes, 1); // sans l'en-tête

        $valides = 0;
        $erreurs = [];
        $doublons = 0;
        $emailsVus = [];

        foreach ($donneesLignes as $numero => $ligne) {
            $donnees = $this->normaliserValeurs($this->mapperLigne($ligne));
            $validation = Validator::make($donnees, $this->reglesLigne());

            if ($validation->fails()) {
                $erreurs[] = [
                    'ligne' => $numero + 2, // +1 en-tête, +1 index humain
                    'messages' => $validation->errors()->all(),
                ];

                continue;
            }

            $email = $donnees['email'] ?? null;
            if ($email && (in_array($email, $emailsVus, true) || Contact::where('email', $email)->exists())) {
                $doublons++;
            }
            if ($email) {
                $emailsVus[] = $email;
            }

            $valides++;
        }

        return [
            'total' => count($donneesLignes),
            'valides' => $valides,
            'doublons' => $doublons,
            'erreurs' => $erreurs,
        ];
    }

    /**
     * Lignes du fichier qui feraient un doublon : même adresse e-mail qu'une fiche
     * existante (adresse principale ou secondaire) ou qu'une autre ligne du fichier ;
     * sans e-mail, même nom qu'une fiche existante. L'import est bloqué tant qu'il y en a.
     *
     * @return list<array{ligne: int, nom: string, email: ?string, raison: string, contact: ?Contact}>
     */
    public function doublons(): array
    {
        $resultat = [];
        $emailsVus = [];
        $parNom = null; // index du carnet par nom, chargé au premier besoin

        $avecEtat = function (string $raison, Contact $existant): string {
            $etat = $existant->etatMasque();

            return $raison.($etat !== null ? ' — fiche '.$etat.', masquée du carnet par défaut' : '');
        };

        foreach (array_slice($this->lireLignes(), 1) as $numero => $ligne) {
            $donnees = $this->normaliserValeurs($this->mapperLigne($ligne));
            if (Validator::make($donnees, $this->reglesLigne())->fails()) {
                continue; // les lignes en erreur sont déjà signalées à part
            }

            $email = mb_strtolower(trim((string) ($donnees['email'] ?? '')));
            $prenom = trim((string) ($donnees['prenom'] ?? ''));
            $nom = trim((string) ($donnees['nom'] ?? ''));
            $libelle = trim($prenom.' '.$nom);

            if ($email !== '') {
                // Toutes les fiches, dormantes et archivées comprises.
                $existant = Contact::with(['categorie', 'etiquettes'])
                    ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                    ->orWhereHas('adressesEmail', fn ($q) => $q->whereRaw('LOWER(TRIM(adresse)) = ?', [$email]))
                    ->first();

                if ($existant) {
                    $resultat[] = ['ligne' => $numero + 2, 'nom' => $libelle, 'email' => $email, 'raison' => $avecEtat('adresse déjà dans le carnet', $existant), 'contact' => $existant];
                    $emailsVus[$email] ??= $numero + 2;

                    continue;
                }
                if (isset($emailsVus[$email])) {
                    $resultat[] = ['ligne' => $numero + 2, 'nom' => $libelle, 'email' => $email, 'raison' => 'même adresse que la ligne '.$emailsVus[$email], 'contact' => null];

                    continue;
                }
                $emailsVus[$email] = $numero + 2;
            }

            // Même nom qu'une fiche existante (même avec une autre adresse, ou sans adresse).
            if ($nom !== '') {
                $parNom ??= Contact::indexParNom();
                $existant = $parNom[Contact::cleNom($prenom, $nom)] ?? null;

                if ($existant) {
                    $raison = 'même nom qu’une fiche existante'
                        .($email !== '' && filled($existant->email) ? ' (autre adresse : '.$existant->email.')' : '');
                    $resultat[] = ['ligne' => $numero + 2, 'nom' => $libelle, 'email' => $email !== '' ? $email : null, 'raison' => $avecEtat($raison, $existant), 'contact' => $existant];
                }
            }
        }

        return $resultat;
    }

    /**
     * Lignes dont l'adresse e-mail a un domaine qui n'existe pas (aucun serveur de
     * messagerie) : un mail y serait refusé (« 550 NXDOMAIN »). Elles sont importées,
     * mais l'adresse est marquée invalide.
     *
     * @return list<array{ligne: int, nom: string, email: string, domaine: string}>
     */
    public function domainesInexistants(): array
    {
        $verificateur = app(\App\Services\Email\VerificateurDomaine::class);
        $resultat = [];

        foreach (array_slice($this->lireLignes(), 1) as $numero => $ligne) {
            $donnees = $this->normaliserValeurs($this->mapperLigne($ligne));
            $email = mb_strtolower(trim((string) ($donnees['email'] ?? '')));
            $domaine = \App\Services\Email\VerificateurDomaine::domaine($email);

            if ($domaine !== null && $verificateur->existe($domaine) === false) {
                $resultat[] = [
                    'ligne' => $numero + 2,
                    'nom' => trim(($donnees['prenom'] ?? '').' '.($donnees['nom'] ?? '')),
                    'email' => $email,
                    'domaine' => $domaine,
                ];
            }
        }

        return $resultat;
    }

    /**
     * Importe les lignes valides (EF-20), ignore et rapporte les invalides. S'il y
     * a des doublons, l'import est bloqué, sauf si l'on choisit de les laisser de
     * côté ($sansDoublons) : seuls les nouveaux contacts sont alors importés.
     */
    public function importer(bool $sansDoublons = false): void
    {
        $doublons = $this->doublons();

        if ($doublons !== [] && ! $sansDoublons) {
            $this->addError('doublons', 'Import bloqué : le fichier contient des contacts déjà présents dans ton carnet. Importe sans les doublons, ou retire ces lignes du fichier.');

            return;
        }

        $lignesDoublons = array_column($doublons, 'ligne');
        $domainesInexistants = array_column($this->domainesInexistants(), 'domaine', 'ligne');
        $lignes = $this->lireLignes();
        $donneesLignes = array_slice($lignes, 1);

        $importes = 0;
        $ignorees = [];

        DB::transaction(function () use ($donneesLignes, $lignesDoublons, $domainesInexistants, &$importes, &$ignorees) {
            foreach ($donneesLignes as $numero => $ligne) {
                if (in_array($numero + 2, $lignesDoublons, true)) {
                    continue; // doublon laissé de côté
                }

                $donnees = $this->normaliserValeurs($this->mapperLigne($ligne));
                $validation = Validator::make($donnees, $this->reglesLigne());

                if ($validation->fails()) {
                    $ignorees[] = [
                        'ligne' => $numero + 2,
                        'messages' => $validation->errors()->all(),
                    ];

                    continue;
                }

                [$colonnes, $categorieNom, $etiquettes] = $this->extraireRelations($donnees);

                // Catégorie par nom (correspondance insensible à la casse, sinon ignorée).
                if ($categorieNom !== null) {
                    $cat = Categorie::whereRaw('LOWER(nom) = ?', [mb_strtolower($categorieNom)])->first();
                    if ($cat) {
                        $colonnes['categorie_id'] = $cat->id;
                    }
                }

                $contact = Contact::create($colonnes);

                if (isset($domainesInexistants[$numero + 2])) {
                    $contact->marquerEmailInvalide('Le domaine « '.$domainesInexistants[$numero + 2].' » n’existe pas (vérifié à l’import) : un mail y serait refusé.');
                }

                // Étiquettes : créées si besoin, puis rattachées.
                if ($etiquettes !== []) {
                    $ids = [];
                    foreach ($etiquettes as $nom) {
                        $ids[] = Etiquette::firstOrCreate(['nom' => $nom])->id;
                    }
                    $contact->etiquettes()->sync($ids);
                }

                $importes++;
            }
        });

        $this->rapport = [
            'importes' => $importes,
            'ignorees' => $ignorees,
            'doublons' => count($lignesDoublons),
            'invalides' => count($domainesInexistants),
        ];
        $this->etape = 'termine';
    }

    public function recommencer(): void
    {
        $this->reset(['fichier', 'etape', 'entetes', 'mapping', 'rapport']);
        $this->etape = 'upload';
    }

    /** Télécharge un modèle CSV pré-rempli (en-têtes + 2 lignes d'exemple). */
    public function telechargerModele()
    {
        $colonnes = array_keys($this->champsDisponibles());

        $exemples = [
            [
                'type' => 'personne', 'nom' => 'Dubois', 'prenom' => 'Marie',
                'fonction' => 'Professeure de yoga', 'email' => 'marie.dubois@exemple.be',
                'telephone' => '+32 475 11 22 33', 'site_web' => 'https://exemple.be',
                'linkedin' => 'linkedin.com/in/marie-dubois', 'instagram' => '@marie.yoga',
                'langues' => 'FR, NL', 'secteur' => 'Bien-être', 'region' => 'Wallonie',
                'adresse_rue' => 'Rue des Fleurs 10', 'adresse_code_postal' => '5000',
                'adresse_ville' => 'Namur', 'adresse_pays' => 'BE',
                'notes' => 'Rencontrée au salon', 'temperature' => 'Intérêt élevé',
                'origine' => 'Salon ou événement', 'origine_precision' => 'Salon Zen Namur 2026',
                'url_sources' => 'instagram.com/marie.yoga', 'date_verification' => '15/10/2026',
                'discipline' => 'Yoga nidra', 'discipline_precision' => 'Aussi méditation guidée',
                'experience_yoga' => 'Professeurs de yoga', 'public_precision' => 'Surtout des adultes',
                'formats_proposes' => 'Cours collectifs, ateliers',
                'fait_observe' => 'Enseigne le nidra ; propose des ateliers.',
                'angle_contact' => 'Explorer le prana en complément du nidra.',
                'role_commercial' => 'Future partenaire', 'priorite_prospection' => 'Haute',
                'interet_exprime' => 'Approfondir le prana', 'besoin_exprime' => 'Formation certifiante',
                'ne_plus_contacter' => 'non', 'url_profil' => 'instagram.com/marie.yoga',
                'categorie' => 'Formation profs de yoga',
                'etiquettes' => 'Prospect|Intéressé formation profs',
            ],
            [
                'type' => 'entreprise', 'nom' => 'Studio Zen SRL', 'email' => 'contact@studiozen.be',
                'telephone' => '+32 81 22 33 44', 'numero_entreprise' => '0403.170.701',
                'numero_tva' => 'BE0403.170.701', 'site_web' => 'https://studiozen.be',
                'secteur' => 'Yoga', 'adresse_rue' => 'Avenue du Calme 5',
                'adresse_code_postal' => '1000', 'adresse_ville' => 'Bruxelles', 'adresse_pays' => 'BE',
                'origine' => 'Recommandation', 'etiquettes' => 'Partenaire',
            ],
        ];

        $ligne = fn (array $valeurs): string => implode(';', array_map(
            fn ($col) => $valeurs[$col] ?? '',
            $colonnes
        ));

        $contenu = "\xEF\xBB\xBF"; // BOM UTF-8 pour Excel
        $contenu .= implode(';', $colonnes)."\r\n";
        foreach ($exemples as $ex) {
            $contenu .= $ligne($ex)."\r\n";
        }

        return response()->streamDownload(
            fn () => print ($contenu),
            'modele-import-contacts.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function render(): View
    {
        return view('livewire.contacts.import-csv', [
            'champs' => $this->champsDisponibles(),
            'apercu' => $this->etape === 'mapping' ? $this->apercu() : null,
        ]);
    }
}
