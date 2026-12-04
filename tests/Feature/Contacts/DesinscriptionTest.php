<?php

use App\Livewire\Assistant\Brief;
use App\Livewire\Contacts\FicheDetail;
use App\Models\Activite;
use App\Models\Contact;
use App\Models\Email;
use App\Models\User;
use App\Services\IA\AssistantFactice;
use App\Services\IA\AssistantIA;
use App\Services\Relances\CalculRelances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('ajoute un lien de désinscription personnel au bas du mail de prospection', function () {
    $this->actingAs(User::factory()->create());
    app()->instance(AssistantIA::class, new AssistantFactice);
    $contact = Contact::factory()->create(['email' => 'marie@exemple.be']);

    $page = Livewire::test(FicheDetail::class, ['contact' => $contact])->call('redigerProspection');

    $contact->refresh();
    expect($contact->desinscription_jeton)->toHaveLength(32);
    expect($page->get('prospectionCorps'))->toEndWith('Vous ne souhaitez plus recevoir mes messages ? [Se désinscrire]('.route('desinscription', $contact->desinscription_jeton).')');

    // Un second brouillon garde le même lien, une seule fois.
    $page->call('redigerProspection');
    expect(substr_count($page->get('prospectionCorps'), '/desinscription/'))->toBe(1);
    expect($contact->fresh()->desinscription_jeton)->toBe($contact->desinscription_jeton);
});

it('n’ouvre qu’une page de confirmation : seul le bouton désinscrit', function () {
    $contact = Contact::factory()->create(['prenom' => 'Marie']);
    $lien = $contact->lienDesinscription();

    $this->get($lien)->assertOk()->assertSee('Confirmer la désinscription');
    expect($contact->fresh()->ne_plus_contacter)->toBeFalse();

    $this->post(route('desinscription.confirmer', $contact->desinscription_jeton))->assertOk()->assertSee('Vous ne recevrez plus de messages de ma part');

    $contact->refresh();
    expect($contact->ne_plus_contacter)->toBeTrue();
    expect($contact->desinscrit_le)->not->toBeNull();
    expect(Activite::where('contact_id', $contact->id)->where('titre', 'Désinscription via le lien du mail')->count())->toBe(1);

    // Un second clic ne change rien ; un lien inconnu donne une page introuvable.
    $this->post(route('desinscription.confirmer', $contact->desinscription_jeton))->assertOk();
    expect(Activite::where('contact_id', $contact->id)->count())->toBe(1);
    $this->get(route('desinscription', 'inconnuinconnuinconnu123'))->assertNotFound();
});

it('liste les désinscriptions dans l’Assistant et les retire des relances', function () {
    $this->actingAs(User::factory()->create());
    $marie = Contact::factory()->create(['prenom' => 'Marie', 'nom' => 'Durand']);
    Email::create([
        'contact_id' => $marie->id, 'direction' => Email::DIRECTION_SORTANT,
        'de' => 'l@exemple.be', 'a' => 'm@exemple.be', 'objet' => 'Journée aura', 'extrait' => '…',
        'date_email' => now()->subDays(10), 'message_id' => uniqid('m', true), 'boite' => 'l@exemple.be',
    ]);
    expect((new CalculRelances(5))->aRelancer()->pluck('contact.id')->all())->toContain($marie->id);

    $marie->desinscrire();

    expect((new CalculRelances(5))->aRelancer()->pluck('contact.id')->all())->not->toContain($marie->id);

    Livewire::test(Brief::class)
        ->assertSee('Désinscriptions')
        ->assertSee('Marie Durand')
        ->call('desinscriptionVue', $marie->id)
        ->assertDontSee('Ne plus contacter » coché automatiquement');

    expect($marie->fresh()->ne_plus_contacter)->toBeTrue();
});

it('bloque le mail de prospection d’un contact qui ne veut plus être contacté', function () {
    $this->actingAs(User::factory()->create());
    app()->instance(AssistantIA::class, new AssistantFactice);
    $contact = Contact::factory()->create();
    $contact->desinscrire();

    Livewire::test(FicheDetail::class, ['contact' => $contact->fresh()])
        ->assertSee('désinscription confirmée par la personne')
        ->call('redigerProspection')
        ->assertSet('prospectionCorps', null)
        ->assertSee('ne souhaite plus être contacté');
});
