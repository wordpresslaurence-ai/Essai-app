<?php

namespace App\Services\IA;

use App\Models\Contact;

/**
 * Assistant IA factice pour les tests (aucun appel réseau, réponses déterministes).
 */
class AssistantFactice implements AssistantIA
{
    /**
     * @param  list<string>  $suggestions
     */
    public function __construct(
        private ?ResultatAnalyse $resultat = null,
        private array $suggestions = [],
        private ?ResultatProspection $prospection = null,
        private ?ResultatProspection $reponse = null,
    ) {}

    public function analyser(Contact $contact): ResultatAnalyse
    {
        return $this->resultat ?? new ResultatAnalyse(
            resume: 'Résumé factice pour '.$contact->nomComplet().'.',
            verdict: 'À relancer.',
            delaiConseille: 'sous 2 jours',
            brouillon: 'Bonjour, je reviens vers vous… (brouillon factice)',
            modele: 'factice',
            intention: 'question',
            temperatureConseillee: 'moyen',
            etapeConseillee: 'qualifie',
            infosCles: ['budget' => null, 'delai' => null, 'dates_rdv' => [], 'decisions' => null],
            promesses: [],
            rdv: ['demande' => false, 'date' => null, 'details' => null],
        );
    }

    public function redigerProspection(Contact $contact, ?string $angle = null, ?int $categorieId = null, bool $avecVocal = true): ResultatProspection
    {
        return $this->prospection ?? new ResultatProspection(
            objet: 'Découvrir la formation Prana Vidya',
            corps: 'Bonjour '.$contact->nomComplet().', (brouillon de prospection factice)'
                .($angle ? ' — '.$angle : ''),
            modele: 'factice',
            vocal: $avecVocal && $contact->canauxVocal() !== []
                ? 'Bonjour '.($contact->prenom ?: $contact->nomComplet()).', c’est Laurence. (vocal de premier contact factice)'
                : null,
        );
    }

    public function redigerReponse(Contact $contact): ResultatProspection
    {
        return $this->reponse ?? new ResultatProspection(
            objet: 'Re: votre message',
            corps: 'Bonjour '.$contact->nomComplet().', (brouillon de réponse factice) Laurence',
            modele: 'factice',
        );
    }

    public function redigerVocalRelance(Contact $contact): string
    {
        return 'Bonjour '.($contact->prenom ?: $contact->nomComplet()).', c’est Laurence. (script de vocal factice)';
    }

    public function redigerMailRelance(Contact $contact): ResultatProspection
    {
        return new ResultatProspection(
            objet: 'Re: Sujet',
            corps: 'Bonjour '.($contact->prenom ?: $contact->nomComplet()).', je reviens vers vous… (relance factice) Laurence',
            modele: 'factice',
        );
    }

    public function redigerReponseTelegram(Contact $contact, string $echange): string
    {
        return 'Bonjour '.$contact->nomComplet().', (réponse Telegram factice)';
    }

    public function devinerProspect(string $adresse, ?string $corps): array
    {
        return [
            'prenom' => 'Jean',
            'nom' => 'Testeur',
            'entreprise' => 'Studio Factice',
            'fonction' => 'Professeur',
            'telephone' => null,
        ];
    }

    public function suggestions(array $contexte): array
    {
        return $this->suggestions;
    }
}
