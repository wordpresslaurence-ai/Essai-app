<?php

use App\Livewire\Assistant\Brief;
use App\Models\Activite;
use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\User;
use App\Services\Email\DetecteurStop;
use App\Services\Email\LecteurFactice;
use App\Services\Email\MessageEmail;
use App\Services\Email\SynchronisationEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('reconnaît les demandes de désinscription, et pas les réponses ordinaires', function (?string $objet, string $texte, bool $attendu) {
    expect(DetecteurStop::detecter($objet, $texte) !== null)->toBe($attendu);
})->with([
    'STOP seul' => ['Re: Journée aura', "STOP\n\nLe 3 déc. 2026, Laurence a écrit :\n> Bonjour", true],
    'Objet STOP' => ['Re: STOP', 'Merci', true],
    'désinscrivez-moi' => ['Re: Journée aura', "Bonjour,\nMerci de me désinscrire de votre liste.\nCordialement", true],
    'ne plus contacter' => ['Re: Prana Vidya', 'Je vous prie de ne plus me contacter.', true],
    'ne souhaite plus recevoir' => [null, 'Je ne souhaite plus recevoir vos mails, merci.', true],
    'unsubscribe' => [null, 'Please unsubscribe me.', true],
    'réponse positive' => ['Re: Journée aura', "Bonjour Laurence,\nAvec plaisir, je viens le 10 janvier ! Il y a un arrêt de bus ?", false],
    'stop dans une phrase' => [null, 'Je fais un stop à Namur avant de venir.', false],
    'notre pied cité' => ['Re: Journée aura', "Oui, ça m'intéresse.\n\nDe : Laurence <laurence@homeharmony.be>\nEnvoyé : jeudi\n—\nVous ne souhaitez plus recevoir mes messages ? Se désinscrire : https://crm.exemple.be/desinscription/abc", false],
    'désinscription citée' => [null, "Merci, à bientôt\n> Pour vous désinscrire, cliquez ici", false],
]);

it('signale la réponse « STOP » dans l’Assistant, à confirmer ou ignorer', function () {
    $this->actingAs(User::factory()->create());
    BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true]);
    $marie = Contact::factory()->create(['prenom' => 'Marie', 'nom' => 'Durand', 'email' => 'marie@exemple.be']);
    $paul = Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Petit', 'email' => 'paul@exemple.be']);

    $messages = [
        new MessageEmail('m1@x', 'marie@exemple.be', ['laurence@homeharmony.be'], 'Re: Journée aura', "Merci de me retirer de votre liste.\n\nLe 2 déc. 2026, Laurence a écrit :\n> Bonjour Marie", Carbon::now()->subHour()),
        new MessageEmail('p1@x', 'paul@exemple.be', ['laurence@homeharmony.be'], 'Re: STOP', 'stop', Carbon::now()->subHour()),
    ];
    $resultat = (new SynchronisationEmails(new LecteurFactice($messages)))->executer();

    expect($resultat->stops)->toBe(['Marie Durand', 'Paul Petit']);
    expect($resultat->resume())->toContain('2 demande(s) de désinscription à confirmer');
    expect($marie->fresh()->ne_plus_contacter)->toBeFalse(); // rien sans confirmation

    Livewire::test(Brief::class)
        ->assertSee('« STOP » ?')
        ->assertSee('Merci de me retirer de votre liste')
        ->call('confirmerStop', $marie->id)
        ->call('ignorerStop', $paul->id)
        ->assertDontSee('« STOP » ?');

    $marie->refresh();
    expect($marie->ne_plus_contacter)->toBeTrue();
    expect(Activite::where('contact_id', $marie->id)->where('titre', 'Désinscription demandée par mail')->count())->toBe(1);
    expect($paul->fresh()->ne_plus_contacter)->toBeFalse();
    expect($paul->fresh()->stop_detecte_le)->toBeNull();
});
