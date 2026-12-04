<?php

use App\Livewire\Contacts\ImportCsv;
use App\Models\Contact;
use App\Models\User;
use App\Services\Prospection\MappeurContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('retire le prénom répété au début du nom', function (?string $prenom, ?string $nom, ?string $attendu) {
    expect(Contact::nomSansPrenom($prenom, $nom))->toBe($attendu);
})->with([
    'nom complet' => ['Shane', 'Shane Phillips', 'Phillips'],
    'casse différente' => ['sandrine', 'Sandrine Martin', 'Martin'],
    'accents' => ['Édith', 'Édith Bessaï', 'Bessaï'],
    'nom composé' => ['Stéphanie', 'Stéphanie Van den Heede', 'Van den Heede'],
    'déjà correct' => ['Shane', 'Phillips', 'Phillips'],
    'prénom composé' => ['Marie', 'Marie-Claire Dupont', 'Marie-Claire Dupont'],
    'nom identique' => ['Martin', 'Martin', 'Martin'],
    'sans prénom' => [null, 'Cubano Hair', 'Cubano Hair'],
]);

it('n’importe plus le prénom en double depuis un CSV', function () {
    $this->actingAs(User::factory()->create());
    $csv = "nom;prenom;email\nShane Phillips;Shane;shane@exemple.be\nMartin;Sandrine;sandrine@exemple.be\n";

    Livewire::test(ImportCsv::class)
        ->set('fichier', UploadedFile::fake()->createWithContent('contacts.csv', $csv))
        ->call('importer')
        ->assertSet('rapport.importes', 2);

    expect(Contact::where('email', 'shane@exemple.be')->sole()->nomComplet())->toBe('Shane Phillips');
    expect(Contact::where('email', 'sandrine@exemple.be')->sole()->nomComplet())->toBe('Sandrine Martin');
});

it('corrige aussi les prospects importés depuis une recherche', function () {
    $colonnes = app(MappeurContact::class)->mapper(['nom' => 'Laure Pepin', 'prenom' => 'Laure', 'email' => 'laure@exemple.be'])['colonnes'];

    expect($colonnes['nom'])->toBe('Pepin');
    expect($colonnes['prenom'])->toBe('Laure');
});
