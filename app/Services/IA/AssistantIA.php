<?php

namespace App\Services\IA;

use App\Models\Contact;

/**
 * Contrat de l'assistant IA. Implémenté par le client Claude (production) et par
 * un assistant factice (tests). Il propose, il n'envoie jamais rien.
 */
interface AssistantIA
{
    /**
     * Analyse le fil d'échanges d'un contact : résumé, faut-il relancer, brouillon.
     */
    public function analyser(Contact $contact): ResultatAnalyse;

    /**
     * Rédige un brouillon de mail de prospection (objet + corps) vers un prof de
     * yoga, à partir du pitch des réglages et du contact. Si le contact a Instagram,
     * LinkedIn ou un téléphone (et $avecVocal), y ajoute le script d'un vocal (~30 s).
     * Ne l'envoie jamais.
     */
    public function redigerProspection(Contact $contact, ?string $angle = null, ?int $categorieId = null, bool $avecVocal = true): ResultatProspection;

    /**
     * Rédige un brouillon de RÉPONSE au dernier e-mail reçu du contact (objet +
     * corps), à partir du fil d'échanges. Ne l'envoie jamais.
     */
    public function redigerReponse(Contact $contact): ResultatProspection;

    /**
     * Rédige le script d'un message vocal de relance (~30 s) à partir du dernier
     * mail envoyé resté sans réponse. Laurence l'enregistre elle-même.
     */
    public function redigerVocalRelance(Contact $contact): string;

    /**
     * Rédige un mail de relance (objet + corps) à partir du dernier mail envoyé
     * resté sans réponse. Ne l'envoie jamais.
     */
    public function redigerMailRelance(Contact $contact): ResultatProspection;

    /**
     * Rédige un brouillon de réponse courte à une conversation Telegram (texte
     * seul, sans objet). Ne l'envoie jamais.
     */
    public function redigerReponseTelegram(Contact $contact, string $echange): string;

    /**
     * Devine l'identité d'un prospect (prénom, nom, entreprise, fonction, téléphone)
     * à partir de son adresse e-mail et du corps de son message (signature). Les
     * champs inconnus restent null. N'invente jamais une coordonnée.
     *
     * @return array{prenom: ?string, nom: ?string, entreprise: ?string, fonction: ?string, telephone: ?string}
     */
    public function devinerProspect(string $adresse, ?string $corps): array;

    /**
     * Suggestions proactives pour le brief du matin, à partir d'un contexte agrégé.
     *
     * @param  array<string, mixed>  $contexte
     * @return list<string>
     */
    public function suggestions(array $contexte): array;
}
