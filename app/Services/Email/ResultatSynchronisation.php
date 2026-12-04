<?php

namespace App\Services\Email;

/**
 * Compte-rendu d'une synchronisation des e-mails (toutes boîtes confondues).
 */
class ResultatSynchronisation
{
    public function __construct(
        public int $emailsImportes = 0,
        public int $tachesCreees = 0,
        public int $ignores = 0,
        public int $boitesLues = 0,
    ) {}

    /** @var list<array{nom: string, objet: string, direction: string}> Détail des mails rattachés. */
    public array $imports = [];

    /** @var list<array{adresse: string, objet: string}> Détail des prospects à créer. */
    public array $prospects = [];

    /** @var list<array{nom: string, adresse: string}> Contacts dont l'adresse est revenue en « non remis ». */
    public array $adressesInvalides = [];

    /** @var list<string> Contacts dont la réponse demande de ne plus être contactés. */
    public array $stops = [];

    public function ajouterStop(string $nom): void
    {
        $this->stops[] = $nom;
    }

    public function ajouterAdresseInvalide(string $nom, string $adresse): void
    {
        $this->adressesInvalides[] = ['nom' => $nom, 'adresse' => $adresse];
    }

    /** Enregistre un mail rattaché (et incrémente le compteur). */
    public function ajouterImport(string $nom, ?string $objet, string $direction): void
    {
        $this->emailsImportes++;
        $this->imports[] = [
            'nom' => $nom,
            'objet' => filled($objet) ? $objet : '(sans objet)',
            'direction' => $direction,
        ];
    }

    /** Enregistre un prospect à créer (et incrémente le compteur). */
    public function ajouterProspect(string $adresse, ?string $objet): void
    {
        $this->tachesCreees++;
        $this->prospects[] = [
            'adresse' => $adresse,
            'objet' => filled($objet) ? $objet : '(sans objet)',
        ];
    }

    /** Résumé lisible pour l'utilisatrice. */
    public function resume(): string
    {
        if ($this->boitesLues === 0) {
            return 'Aucune boîte e-mail active : ajoute une boîte dans les Réglages.';
        }

        $parts = [];
        $parts[] = $this->boitesLues.' boîte(s) lue(s)';
        $parts[] = $this->emailsImportes.' e-mail(s) importé(s)';
        if ($this->tachesCreees > 0) {
            $parts[] = $this->tachesCreees.' tâche(s) « créer le prospect »';
        }
        if ($this->stops !== []) {
            $parts[] = count($this->stops).' demande(s) de désinscription à confirmer';
        }
        if ($this->adressesInvalides !== []) {
            $parts[] = count($this->adressesInvalides).' adresse(s) e-mail invalide(s) (mail non remis)';
        }

        return ucfirst(implode(', ', $parts)).'.';
    }
}
