<?php

use App\Livewire\Contacts\FicheDetail;
use App\Models\BoiteEmail;
use App\Models\Categorie;
use App\Models\Contact;
use App\Models\Pole;
use App\Models\User;
use App\Services\Email\DeposeBrouillon;
use App\Services\IA\AssistantFactice;
use App\Services\IA\AssistantIA;
use App\Services\IA\ResultatProspection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    app()->instance(AssistantIA::class, new AssistantFactice(prospection: new ResultatProspection(
        objet: 'Formation Prana Vidya', corps: "Bonjour Marie,\n\nLe programme : https://exemple.be/programme\n\nLaurence", modele: 'factice',
    )));
});

/** Faux dépôt : garde ce qui a été demandé au lieu de se connecter. */
function fauxDepot(): object
{
    $faux = new class extends DeposeBrouillon
    {
        public array $appels = [];

        public function deposer(BoiteEmail $boite, string $destinataire, string $objet, string $corps): string
        {
            $this->appels[] = compact('boite', 'destinataire', 'objet', 'corps');

            return 'INBOX.Drafts';
        }
    };
    app()->instance(DeposeBrouillon::class, $faux);

    return $faux;
}

it('dépose le mail de prospection dans les brouillons de la boîte du pôle du contact', function () {
    $faux = fauxDepot();
    $yoga = Pole::create(['nom' => 'Yoga']);
    $web = Pole::create(['nom' => 'Web']);
    $boiteWeb = BoiteEmail::factory()->create(['email' => 'web@exemple.be', 'pole_id' => $web->id, 'active' => true]);
    $boiteYoga = BoiteEmail::factory()->create(['email' => 'yoga@exemple.be', 'pole_id' => $yoga->id, 'active' => true]);
    $categorie = Categorie::create(['pole_id' => $yoga->id, 'nom' => 'Profs de yoga']);
    $contact = Contact::factory()->create(['email' => 'marie@exemple.be', 'categorie_id' => $categorie->id]);

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->call('redigerProspection')
        ->assertSee('Mettre dans mes brouillons')
        ->assertSee('Ouvrir dans ma messagerie')
        ->call('deposerBrouillon')
        ->assertSee('Brouillon déposé dans « INBOX.Drafts » de yoga@exemple.be');

    expect($faux->appels)->toHaveCount(1);
    expect($faux->appels[0]['boite']->id)->toBe($boiteYoga->id);
    expect($faux->appels[0]['destinataire'])->toBe('marie@exemple.be');
    expect($faux->appels[0]['objet'])->toBe('Formation Prana Vidya');

    // On peut choisir une autre boîte.
    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->call('redigerProspection')
        ->set('boiteBrouillonId', (string) $boiteWeb->id)
        ->call('deposerBrouillon');
    expect($faux->appels[1]['boite']->id)->toBe($boiteWeb->id);
});

it('explique l’échec du dépôt sans rien perdre du brouillon', function () {
    app()->instance(DeposeBrouillon::class, new class extends DeposeBrouillon
    {
        public function deposer(BoiteEmail $boite, string $destinataire, string $objet, string $corps): string
        {
            throw new RuntimeException('Connexion à la boîte impossible : mot de passe refusé.');
        }
    });
    BoiteEmail::factory()->create(['active' => true]);
    $contact = Contact::factory()->create(['email' => 'marie@exemple.be']);

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->call('redigerProspection')
        ->call('deposerBrouillon')
        ->assertSee('mot de passe refusé')
        ->assertSet('prospectionObjet', 'Formation Prana Vidya');
});

it('construit un e-mail aux liens cliquables, avec un objet accentué', function () {
    $message = DeposeBrouillon::construireMessage('yoga@exemple.be', 'marie@exemple.be', 'Séance découverte', "Bonjour,\nLe programme : https://exemple.be/p?a=1&b=2\nÀ bientôt");

    expect($message)->toContain("To: marie@exemple.be\r\n");
    expect($message)->toContain('Subject: =?UTF-8?B?');
    expect($message)->toContain('multipart/alternative');
    expect($message)->toMatch('/Message-ID: <crm-[0-9a-f]{24}@exemple\\.be>/');

    $html = DeposeBrouillon::htmlAvecLiens("Bonjour,\nLe programme : https://exemple.be/p?a=1&b=2\n- https://seul.be");
    expect($html)->toBe('Bonjour,<br><a href="https://exemple.be/p?a=1&amp;b=2">Le programme</a><br>- <a href="https://seul.be">https://seul.be</a>');
});

it('propose le script d’un vocal sous le mail quand le contact a Instagram', function () {
    app()->instance(AssistantIA::class, new AssistantFactice());
    $contact = Contact::factory()->create(['prenom' => 'Marie', 'instagram' => '@marie.yoga', 'telephone' => null, 'linkedin' => null]);

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->call('redigerProspection')
        ->assertSee('Script du vocal')
        ->assertSee('https://instagram.com/marie.yoga')
        ->assertSet('prospectionVocal', 'Bonjour Marie, c’est Laurence. (vocal de premier contact factice)');

    expect(App\Models\Activite::where('contact_id', $contact->id)->first()->notes)->toContain('Script du vocal');
});

it('ne propose pas de vocal sans Instagram, LinkedIn ni téléphone', function () {
    app()->instance(AssistantIA::class, new AssistantFactice());
    $contact = Contact::factory()->create(['instagram' => null, 'telephone' => null, 'linkedin' => null]);

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->call('redigerProspection')
        ->assertDontSee('Script du vocal')
        ->assertSet('prospectionVocal', null);
});

it('ne rend cliquable que le texte entre crochets d’un lien [texte](adresse)', function () {
    $texte = "Bonjour Marie,\nPour tout savoir : [Découvrir la journée](https://exemple.be/aura?a=1&b=2), ou [Réserver une visio](https://cal.exemple.be/visio).\n[Se désinscrire](https://crm.exemple.be/desinscription/abc)\nLe programme : https://exemple.be/p";

    expect(DeposeBrouillon::htmlAvecLiens($texte))->toBe(
        'Bonjour Marie,<br>'
        .'Pour tout savoir : <a href="https://exemple.be/aura?a=1&amp;b=2">Découvrir la journée</a>, ou <a href="https://cal.exemple.be/visio">Réserver une visio</a>.<br>'
        .'<a href="https://crm.exemple.be/desinscription/abc">Se désinscrire</a><br>'
        .'<a href="https://exemple.be/p">Le programme</a>'
    );

    expect(DeposeBrouillon::texteBrut($texte))->toBe(
        "Bonjour Marie,\n"
        ."Pour tout savoir : Découvrir la journée (https://exemple.be/aura?a=1&b=2), ou Réserver une visio (https://cal.exemple.be/visio).\n"
        ."Se désinscrire : https://crm.exemple.be/desinscription/abc\n"
        .'Le programme : https://exemple.be/p'
    );

    // La partie texte du brouillon n'affiche pas les crochets.
    $message = DeposeBrouillon::construireMessage('yoga@exemple.be', 'marie@exemple.be', 'Journée', "Voir : [Découvrir la journée](https://exemple.be/aura)");
    expect(quoted_printable_decode($message))->toContain('Voir : Découvrir la journée (https://exemple.be/aura)');
});
