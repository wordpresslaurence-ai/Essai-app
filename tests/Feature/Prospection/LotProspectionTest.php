<?php

use App\Livewire\Contacts\Liste;
use App\Livewire\Prospection\Lot;
use App\Models\Activite;
use App\Models\BoiteEmail;
use App\Models\Categorie;
use App\Models\Contact;
use App\Models\LotProspection;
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
});

/** Faux dépôt : garde les brouillons au lieu de se connecter à la boîte. */
function depotLot(bool $echoue = false): object
{
    $faux = new class($echoue) extends DeposeBrouillon
    {
        public array $appels = [];

        public function __construct(private bool $echoue) {}

        public function deposer(BoiteEmail $boite, string $destinataire, string $objet, string $corps): string
        {
            if ($this->echoue) {
                throw new RuntimeException('Connexion à la boîte impossible.');
            }
            $this->appels[] = compact('boite', 'destinataire', 'objet', 'corps');

            return 'INBOX.Drafts';
        }
    };
    app()->instance(DeposeBrouillon::class, $faux);

    return $faux;
}

it('crée un lot avec les contacts filtrés qui peuvent recevoir un mail (30 au plus)', function () {
    $pole = Pole::create(['nom' => 'Prana']);
    $coiffeurs = Categorie::create(['pole_id' => $pole->id, 'nom' => 'Coiffeurs', 'offre' => 'Journée aura et chakras']);
    $boite = BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'pole_id' => $pole->id, 'active' => true]);

    $ok = Contact::factory()->count(32)->create(['categorie_id' => $coiffeurs->id]);
    Contact::factory()->create(['categorie_id' => $coiffeurs->id, 'email' => null]);
    Contact::factory()->create(['categorie_id' => $coiffeurs->id, 'ne_plus_contacter' => true]);
    $invalide = Contact::factory()->create(['categorie_id' => $coiffeurs->id]);
    $invalide->forceFill(['email_invalide_le' => now()])->save();
    Contact::factory()->create(); // autre catégorie

    Livewire::test(Liste::class)
        ->call('reinitialiserFiltres')
        ->set('categorie', (string) $coiffeurs->id)
        ->call('creerLot')
        ->assertRedirect(route('prospection.lot', LotProspection::sole()));

    $lot = LotProspection::sole();
    expect($lot->lignes()->count())->toBe(30);
    expect($lot->categorie_id)->toBe($coiffeurs->id);
    expect($lot->boite_email_id)->toBe($boite->id);
    expect($lot->lignes()->pluck('contact_id')->diff($ok->pluck('id')))->toBeEmpty();
});

it('rédige chaque mail comme sur la fiche, avec l’angle donné pour le contact, et le dépose dans les brouillons', function () {
    $depot = depotLot();
    $pole = Pole::create(['nom' => 'Prana']);
    $offre = Categorie::create(['pole_id' => $pole->id, 'nom' => 'Journée aura', 'offre' => 'Journée aura et chakras']);
    $boite = BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true]);
    app()->instance(AssistantIA::class, new AssistantFactice);

    $marie = Contact::factory()->create(['prenom' => 'Marie', 'email' => 'marie@exemple.be', 'angle_contact' => 'salon bio', 'instagram' => '@marie']);
    $paul = Contact::factory()->create(['prenom' => 'Paul', 'email' => 'paul@exemple.be', 'angle_contact' => null]);
    $lot = LotProspection::creerPour([$marie->id, $paul->id]);
    $lignes = $lot->lignes;

    $page = Livewire::test(Lot::class, ['lot' => $lot])
        ->assertSet('angles.'.$lignes[0]->id, '') // pas d'angle par défaut, même si la fiche en a un
        ->set('angles.'.$lignes[0]->id, 'salon bio')
        ->set('angles.'.$lignes[1]->id, 'spécialiste du balayage')
        ->set('categorieId', (string) $offre->id)
        ->set('boiteId', (string) $boite->id)
        ->call('lancer')
        ->assertHasNoErrors();

    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeFalse();

    expect($lot->fresh()->statut)->toBe(LotProspection::TERMINE);
    expect($depot->appels)->toHaveCount(2);
    expect($depot->appels[0]['destinataire'])->toBe('marie@exemple.be');
    expect($depot->appels[0]['corps'])->toContain('salon bio')->toContain('[Se désinscrire](');
    expect($depot->appels[1]['corps'])->toContain('spécialiste du balayage');
    expect(Activite::where('contact_id', $marie->id)->where('titre', 'Brouillon de prospection déposé')->count())->toBe(1);

    // Un contact qui a déjà son brouillon n'est pas repris dans un nouveau lot.
    Contact::factory()->create(['email' => 'nouveau@exemple.be']);
    Livewire::test(Liste::class)->call('reinitialiserFiltres')->call('creerLot');
    expect(LotProspection::latest('id')->first()->lignes()->pluck('contact_id')->all())->not->toContain($marie->id);
});

it('s’arrête après trois erreurs à la suite, et peut réessayer', function () {
    depotLot(echoue: true);
    app()->instance(AssistantIA::class, new AssistantFactice);
    $pole = Pole::create(['nom' => 'Prana']);
    $offre = Categorie::create(['pole_id' => $pole->id, 'nom' => 'Journée aura', 'offre' => 'Journée aura']);
    $boite = BoiteEmail::factory()->create(['active' => true]);
    $contacts = Contact::factory()->count(5)->create();
    $lot = LotProspection::creerPour($contacts->pluck('id')->all(), $offre->id);

    $page = Livewire::test(Lot::class, ['lot' => $lot])->set('boiteId', (string) $boite->id)->call('lancer');
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeFalse();

    expect($lot->fresh()->statut)->toBe(LotProspection::PREPARATION);
    expect($lot->lignes()->where('statut', LotProspection::ERREUR)->count())->toBe(3);

    $page->call('reessayer');
    expect($lot->lignes()->where('statut', LotProspection::ATTENTE)->count())->toBe(5);
});

it('exige l’offre et la boîte avant de lancer', function () {
    $lot = LotProspection::creerPour([Contact::factory()->create()->id]);
    $lot->update(['boite_email_id' => null]);

    Livewire::test(Lot::class, ['lot' => $lot])
        ->set('boiteId', '')
        ->call('lancer')
        ->assertHasErrors(['categorieId', 'boiteId']);

    expect($lot->fresh()->statut)->toBe(LotProspection::PREPARATION);
});

it('propose de reprendre un lot pas terminé depuis le carnet', function () {
    $lot = LotProspection::creerPour(Contact::factory()->count(2)->create()->pluck('id')->all());

    Livewire::test(Liste::class)
        ->assertSee('Un lot de mails de prospection n')
        ->assertSee('0 brouillon(s) sur 2')
        ->assertSeeHtml(route('prospection.lot', $lot));

    $lot->update(['statut' => LotProspection::TERMINE]);
    Livewire::test(Liste::class)->assertDontSee('Reprendre le lot');
});
