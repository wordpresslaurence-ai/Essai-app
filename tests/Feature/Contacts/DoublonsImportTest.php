<?php

use App\Livewire\Contacts\ImportCsv;
use App\Livewire\Contacts\Liste;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('bloque l’import quand le fichier contient des contacts déjà présents', function () {
    $existant = Contact::factory()->create(['prenom' => 'Stéphanie', 'nom' => 'Van den Heede', 'email' => 'stephanie@salon.be']);
    Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Sansmail', 'email' => null]);

    $csv = "prenom;nom;email\n"
        ."Stéphanie;Stéphanie Van den Heede;Stephanie@Salon.be\n" // même adresse (casse différente)
        ."Paul;Sansmail;\n"                                       // sans e-mail, même nom
        ."Anne;Nouvelle;anne@exemple.be\n"
        ."Anne;Copie;anne@exemple.be\n";                          // deux fois dans le fichier
    $fichier = UploadedFile::fake()->createWithContent('contacts.csv', $csv);

    $page = Livewire::test(ImportCsv::class)
        ->set('fichier', $fichier)
        ->assertSee('Import bloqué')
        ->assertSee('adresse déjà dans le carnet')
        ->assertSee('même nom qu’une fiche existante')
        ->assertSee('même adresse que la ligne 4');

    expect(collect($page->instance()->doublons())->pluck('ligne')->all())->toBe([2, 3, 5]);
    expect($page->instance()->doublons()[0]['contact']->id)->toBe($existant->id);

    $page->call('importer')->assertHasErrors(['doublons'])->assertSet('etape', 'mapping');
    expect(Contact::count())->toBe(2);
});

it('importe normalement un fichier sans doublon', function () {
    Contact::factory()->create(['email' => 'deja@exemple.be']);
    $fichier = UploadedFile::fake()->createWithContent('contacts.csv', "prenom;nom;email\nAnne;Nouvelle;anne@exemple.be\n");

    Livewire::test(ImportCsv::class)
        ->set('fichier', $fichier)
        ->assertDontSee('Import bloqué')
        ->call('importer')
        ->assertSet('etape', 'termine')
        ->assertSet('rapport.importes', 1);
});

it('signale dans le carnet les fiches qui partagent une adresse e-mail et les montre côte à côte', function () {
    Contact::factory()->create(['prenom' => 'Stéphanie', 'nom' => 'Van den Heede', 'email' => 'stephanie@salon.be']);
    Contact::factory()->create(['prenom' => 'Stéphanie', 'nom' => 'Stéphanie Van den Heede', 'email' => 'Stephanie@salon.be']);
    Contact::factory()->create(['prenom' => 'Marie', 'nom' => 'Unique', 'email' => 'marie@exemple.be']);

    Livewire::test(Liste::class)
        ->assertSee('2 fiches partagent leur adresse e-mail')
        ->set('doublons', true)
        ->assertSee('Stéphanie Van den Heede')
        ->assertSee('Stéphanie Stéphanie Van den Heede')
        ->assertDontSee('Marie Unique')
        ->assertSee('Revenir au carnet complet');
});

it('ne compte pas comme doublon une personne qui a l’adresse de son entreprise', function () {
    $salon = Contact::factory()->entreprise()->create(['nom' => 'Mallia Coiffure', 'email' => 'contact@salon.be']);
    Contact::factory()->create(['prenom' => 'Lia', 'nom' => 'Mallia', 'email' => 'Contact@salon.be', 'entreprise_id' => $salon->id]);

    // Un vrai doublon de l'entreprise reste signalé.
    Livewire::test(Liste::class)->assertDontSee('partagent leur adresse e-mail');

    Contact::factory()->entreprise()->create(['nom' => 'Mallia Coiffure (copie)', 'email' => 'contact@salon.be']);
    Livewire::test(Liste::class)
        ->assertSee('2 fiches partagent leur adresse e-mail')
        ->set('doublons', true)
        ->assertSee('Mallia Coiffure (copie)')
        ->assertDontSee('Lia Mallia');
});

it('importe seulement les nouveaux contacts quand on choisit de laisser les doublons de côté', function () {
    Contact::factory()->create(['prenom' => 'Stéphanie', 'nom' => 'Van den Heede', 'email' => 'stephanie@salon.be']);

    $csv = "prenom;nom;email\n"
        ."Stéphanie;Stéphanie Van den Heede;stephanie@salon.be\n"
        ."Anne;Nouvelle;anne@exemple.be\n"
        ."Anne;Copie;anne@exemple.be\n";
    $fichier = UploadedFile::fake()->createWithContent('contacts.csv', $csv);

    Livewire::test(ImportCsv::class)
        ->set('fichier', $fichier)
        ->assertSee('Importer sans les doublons (1)')
        ->call('importer', true)
        ->assertSet('etape', 'termine')
        ->assertSet('rapport.importes', 1)
        ->assertSet('rapport.doublons', 2)
        ->assertSee('2 doublon(s) laissé(s) de côté');

    expect(Contact::count())->toBe(2);
    expect(Contact::where('nom', 'Nouvelle')->exists())->toBeTrue();
    expect(Contact::where('nom', 'Van den Heede')->sole()->prenom)->toBe('Stéphanie'); // fiche existante intacte
});

it('repère les doublons parmi les fiches dormantes et archivées, aussi par le nom', function () {
    $pole = App\Models\Pole::create(['nom' => 'Prana']);
    $dormant = App\Models\Categorie::create(['pole_id' => $pole->id, 'nom' => 'Dormant', 'masquer_par_defaut' => true]);
    $endormie = Contact::factory()->create(['prenom' => 'Élise', 'nom' => 'Martin', 'email' => 'elise.ancienne@exemple.be', 'categorie_id' => $dormant->id]);
    $etiquetee = Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Lenoir', 'email' => null]);
    $etiquetee->etiquettes()->attach(App\Models\Etiquette::create(['nom' => 'dormant', 'masquer_par_defaut' => true]));
    $archivee = Contact::factory()->create(['prenom' => 'Zoé', 'nom' => 'Blanc', 'email' => 'zoe@exemple.be']);
    $archivee->forceFill(['archived_at' => now()])->save();

    $csv = "prenom;nom;email\n"
        ."Elise;Elise Martin;elise@nouvelle-adresse.be\n" // même nom (sans accent, prénom répété), autre adresse
        ."Paul;Lenoir;paul@exemple.be\n"                  // même nom qu'une fiche à l'étiquette « dormant »
        ."Zoé;Blanc;ZOE@exemple.be\n"                    // même adresse qu'une fiche archivée
        ."Anne;Nouvelle;anne@exemple.be\n";
    $page = Livewire::test(ImportCsv::class)->set('fichier', UploadedFile::fake()->createWithContent('contacts.csv', $csv));

    $doublons = collect($page->instance()->doublons())->keyBy('ligne');
    expect($doublons->keys()->all())->toBe([2, 3, 4]);
    expect($doublons[2]['contact']->id)->toBe($endormie->id);
    expect($doublons[2]['raison'])->toBe('même nom qu’une fiche existante (autre adresse : elise.ancienne@exemple.be) — fiche dormant, masquée du carnet par défaut');
    expect($doublons[3]['raison'])->toContain('fiche dormant');
    expect($doublons[4]['raison'])->toBe('adresse déjà dans le carnet — fiche archivé, masquée du carnet par défaut');

    $page->call('importer', true)->assertSet('rapport.importes', 1);
});

it('signale à l’import des prospects un même nom qu’une fiche dormante', function () {
    $pole = App\Models\Pole::create(['nom' => 'Prana']);
    $dormant = App\Models\Categorie::create(['pole_id' => $pole->id, 'nom' => 'Dormant', 'masquer_par_defaut' => true]);
    $fiche = Contact::factory()->create(['prenom' => 'Laure', 'nom' => 'Pepin', 'email' => 'laure@ancien.be', 'categorie_id' => $dormant->id]);
    $deja = Contact::factory()->create(['prenom' => 'Max', 'nom' => 'Roux', 'email' => 'max@exemple.be', 'categorie_id' => $dormant->id]);

    $recherche = App\Models\RechercheProspection::create(['nom' => 'Test', 'categorie_id' => $dormant->id, 'offre_copie' => '', 'sources' => ['web'], 'nombre' => 6]);
    $homonyme = App\Models\CandidatProspection::create(['recherche_prospection_id' => $recherche->id, 'nom' => 'Pepin', 'email' => 'laure@nouveau.be', 'donnees' => ['prenom' => 'Laure', 'nom' => 'Pepin']]);
    $memeAdresse = App\Models\CandidatProspection::create(['recherche_prospection_id' => $recherche->id, 'nom' => 'Roux', 'email' => 'MAX@exemple.be', 'donnees' => ['prenom' => 'Max']]);

    $resultat = app(App\Services\Prospection\Dedoublonnage::class)->pour(collect([$homonyme, $memeAdresse]));

    expect($resultat[$homonyme->id]['type'])->toBe('nouveau');
    expect($resultat[$homonyme->id]['nom_partage_id'])->toBe($fiche->id);
    expect($resultat[$homonyme->id]['nom_partage_etat'])->toBe('dormant');
    expect($resultat[$memeAdresse->id])->toMatchArray(['type' => 'crm', 'contact_id' => $deja->id, 'etat' => 'dormant']);
});
