<?php

use App\Livewire\Newsletters\Editeur;
use App\Livewire\Newsletters\Liste;
use App\Livewire\Reglages\Newsletter as ReglagesNewsletter;
use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\Newsletter;
use App\Models\Parametre;
use App\Models\User;
use App\Services\Newsletter\EnvoiSmtp;
use App\Services\Newsletter\RenduNewsletter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** Faux envoi : garde les mails au lieu de se connecter au serveur. */
function envoiFactice(bool $echoue = false): object
{
    $faux = new class($echoue) extends EnvoiSmtp
    {
        public array $envois = [];

        public function __construct(private bool $echoue) {}

        public function envoyer(BoiteEmail $boite, string $nomExpediteur, string $destinataire, string $objet, string $html, string $texte, array $entetes = []): void
        {
            if ($this->echoue) {
                throw new RuntimeException('La boîte refuse la connexion d’envoi : vérifie son mot de passe dans Réglages → Boîtes e-mail.');
            }
            $this->envois[] = compact('boite', 'nomExpediteur', 'destinataire', 'objet', 'html', 'texte', 'entetes');
        }
    };
    app()->instance(EnvoiSmtp::class, $faux);

    return $faux;
}

it('met en page la newsletter : HTML complet, prénom, liens, désinscription et version texte', function () {
    $n = new Newsletter(['objet' => 'Décembre', 'apercu' => 'Une respiration pour l’hiver', 'blocs' => [
        ['type' => 'titre', 'texte' => 'Bonjour {prenom},'],
        ['type' => 'texte', 'texte' => "Un **tip** pour l'hiver.\n\nInfos : [Découvrir la journée](https://www.homeharmony.be/aura?a=1&b=2)"],
        ['type' => 'separateur'],
        ['type' => 'bouton', 'texte' => 'Réserver', 'url' => 'https://www.homeharmony.be/reserver'],
        ['type' => 'inconnu', 'texte' => 'ignoré'],
    ]]);
    $marie = new Contact(['prenom' => 'Marie']);
    $rendu = app(RenduNewsletter::class);

    $html = $rendu->html($n, $marie, 'https://crm.exemple.be/newsletter/desinscription/abc');
    expect($html)->toStartWith('<!DOCTYPE html>')->toContain('<html lang="fr"')
        ->toContain('Bonjour Marie,')
        ->toContain('<strong>tip</strong>')
        ->toContain('<a href="https://www.homeharmony.be/aura?a=1&amp;b=2" style="color:#A88A3C;text-decoration:underline">Découvrir la journée</a>')
        ->toContain('>Réserver</a>')
        ->toContain('https://crm.exemple.be/newsletter/desinscription/abc')
        ->toContain('Une respiration pour l’hiver')
        ->not->toContain('ignoré');

    expect($rendu->html($n, new Contact))->toContain('Bonjour,');

    $texte = $rendu->texte($n, $marie, 'https://crm.exemple.be/newsletter/desinscription/abc');
    expect($texte)->toContain('BONJOUR MARIE,')
        ->toContain('Infos : Découvrir la journée (https://www.homeharmony.be/aura?a=1&b=2)')
        ->toContain('Réserver : https://www.homeharmony.be/reserver')
        ->toContain('Se désinscrire de la newsletter : https://crm.exemple.be/newsletter/desinscription/abc');
});

it('écrit une newsletter par blocs, et envoie un test depuis la boîte choisie', function () {
    $this->actingAs(User::factory()->create());
    $envoi = envoiFactice();
    $boite = BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true]);
    Parametre::instance()->update(['newsletter_boite_id' => $boite->id, 'newsletter_expediteur' => 'Laurence · Home Harmony']);

    Livewire::test(Liste::class)->call('nouvelle');
    $n = Newsletter::sole();

    Livewire::test(Editeur::class, ['newsletter' => $n])
        ->assertSet('adresseTest', 'laurence@homeharmony.be')
        ->set('objet', 'Décembre : revenir au souffle')
        ->call('ajouterBloc', 'bouton')
        ->set('blocs.1.texte', 'Une respiration pour l’hiver, {prenom}.')
        ->set('blocs.2.texte', 'Découvrir la journée')
        ->set('blocs.2.url', 'pas une adresse')
        ->call('enregistrer')
        ->assertHasErrors(['blocs.2.url'])
        ->set('blocs.2.url', 'https://www.homeharmony.be/aura')
        ->call('deplacer', 2, -1)
        ->call('envoyerTest')
        ->assertHasNoErrors()
        ->assertSee('Test envoyé à laurence@homeharmony.be');

    $n->refresh();
    expect($n->objet)->toBe('Décembre : revenir au souffle');
    expect(collect($n->blocs)->pluck('type')->all())->toBe(['titre', 'bouton', 'texte']);
    expect($n->test_envoye_le)->not->toBeNull();
    expect($envoi->envois[0]['objet'])->toBe('[TEST] Décembre : revenir au souffle');
    expect($envoi->envois[0]['nomExpediteur'])->toBe('Laurence · Home Harmony');
    expect($envoi->envois[0]['html'])->toContain('Une respiration pour l’hiver, Marie.');
});

it('explique un envoi test impossible', function () {
    $this->actingAs(User::factory()->create());
    $n = Newsletter::create(['objet' => 'Test', 'blocs' => []]);

    Livewire::test(Editeur::class, ['newsletter' => $n])
        ->set('adresseTest', 'moi@exemple.be')
        ->call('envoyerTest')
        ->assertSee('Choisis d’abord la boîte d’envoi');

    envoiFactice(echoue: true);
    Parametre::instance()->update(['newsletter_boite_id' => BoiteEmail::factory()->create()->id]);
    Livewire::test(Editeur::class, ['newsletter' => $n])
        ->set('adresseTest', 'moi@exemple.be')
        ->call('envoyerTest')
        ->assertSee('La boîte refuse la connexion d’envoi');
});

it('enregistre l’identité de la newsletter et sert ses images publiquement', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $boite = BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true]);

    Livewire::test(ReglagesNewsletter::class)
        ->assertSet('boiteId', (string) $boite->id)
        ->set('logo', UploadedFile::fake()->image('logo.png', 1600, 1600))
        ->set('adresse', 'Braine-l’Alleud, Belgique')
        ->call('enregistrerIdentite')
        ->assertHasNoErrors();

    $p = Parametre::instance()->fresh();
    expect($p->newsletter_logo)->toStartWith('newsletter/');
    Storage::disk('local')->assertExists($p->newsletter_logo);

    auth()->logout();
    $this->get(route('newsletter.image', basename($p->newsletter_logo)))->assertOk();
    $this->get(route('newsletter.image', 'inconnu.png'))->assertNotFound();

    $html = app(RenduNewsletter::class)->html(new Newsletter(['objet' => 'X', 'blocs' => []]));
    expect($html)->toContain(route('newsletter.image', basename($p->newsletter_logo)))->toContain('Braine-l’Alleud, Belgique');
});

it('désinscrit de la newsletter par le lien, et en un clic depuis la messagerie', function () {
    $marie = Contact::factory()->create(['prenom' => 'Marie']);
    $marie->inscrireNewsletter('formulaire du site');
    $marie->lienDesinscription();
    $jeton = $marie->fresh()->desinscription_jeton;

    $this->get(route('newsletter.desinscription', $jeton))->assertOk()->assertSee('Me désinscrire');
    expect($marie->fresh()->abonneNewsletter())->toBeTrue();

    // Bouton « Se désinscrire » de Gmail / Outlook : un POST sans jeton CSRF.
    $this->post(route('newsletter.desinscription.confirmer', $jeton), ['List-Unsubscribe' => 'One-Click'])
        ->assertOk()->assertSee('Vous ne recevrez plus ma newsletter');
    expect($marie->fresh()->abonneNewsletter())->toBeFalse();
    expect($marie->fresh()->ne_plus_contacter)->toBeFalse();
});

it('explique pourquoi le test ne part pas, et complète un lien sans https://', function () {
    $this->actingAs(User::factory()->create());
    $envoi = envoiFactice();
    Parametre::instance()->update(['newsletter_boite_id' => BoiteEmail::factory()->create()->id]);
    $n = Newsletter::create(['objet' => 'Décembre', 'blocs' => [['type' => 'bouton', 'texte' => 'Réserver', 'url' => '']]]);

    $page = Livewire::test(Editeur::class, ['newsletter' => $n])
        ->set('adresseTest', 'moi@exemple.be')
        ->set('blocs.0.url', 'www.homeharmony.be/aura')
        ->assertSet('blocs.0.url', 'https://www.homeharmony.be/aura')
        ->set('apercu', str_repeat('a', 300))
        ->call('envoyerTest')
        ->assertSee('Le test n')
        ->assertSee('La phrase d’aperçu est trop longue');
    expect($envoi->envois)->toBe([]);

    $page->set('apercu', 'Court')->call('envoyerTest')->assertSee('Test envoyé à moi@exemple.be');
    expect($envoi->envois)->toHaveCount(1);
});

it('affiche une image en pleine largeur, à la moitié, au tiers ou au quart', function () {
    $rendu = app(RenduNewsletter::class);
    $image = fn (?string $taille) => new Newsletter(['objet' => 'X', 'blocs' => [array_filter(['type' => 'image', 'image' => 'newsletter/abcdefghijklmnopqrstuvwx.png', 'taille' => $taille])]]);

    expect($rendu->html($image(null)))->toContain('width="536"');
    expect($rendu->html($image('moitie')))->toContain('width="268"')->toContain('width:268px;max-width:100%');
    expect($rendu->html($image('tiers')))->toContain('width="179"');
    expect($rendu->html($image('quart')))->toContain('width="134"');

    $this->actingAs(User::factory()->create());
    $n = Newsletter::create(['objet' => 'X', 'blocs' => []]);
    Livewire::test(Editeur::class, ['newsletter' => $n])
        ->call('ajouterBloc', 'image')
        ->assertSet('blocs.0.taille', 'pleine')
        ->assertSee('1/3')
        ->set('blocs.0.taille', 'tiers')
        ->call('enregistrer');
    expect($n->fresh()->blocs[0]['taille'])->toBe('tiers');
});

it('utilise Georgia pour les titres et Helvetica pour le texte, sans police à télécharger', function () {
    $html = app(RenduNewsletter::class)->html(new Newsletter(['objet' => 'X', 'blocs' => [
        ['type' => 'titre', 'texte' => 'Bonjour'], ['type' => 'texte', 'texte' => 'Un tip'],
    ]]));

    expect($html)->not->toContain('fonts.googleapis.com')
        ->toContain("font-family:Georgia, 'Times New Roman', serif")
        ->toContain("font-family:'Helvetica Neue', Helvetica, Arial, sans-serif")
        ->toContain('<!--[if mso]>');
});
