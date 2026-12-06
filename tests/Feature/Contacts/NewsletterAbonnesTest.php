<?php

use App\Http\Controllers\WebhookNewsletterController;
use App\Livewire\Contacts\FicheDetail;
use App\Livewire\Contacts\Liste;
use App\Livewire\Reglages\Newsletter;
use App\Models\Activite;
use App\Models\Contact;
use App\Models\Parametre;
use App\Models\User;
use App\Services\IA\AssistantFactice;
use App\Services\IA\AssistantIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('invite à la newsletter au bas du mail de prospection, et inscrit en un clic', function () {
    $this->actingAs(User::factory()->create());
    app()->instance(AssistantIA::class, new AssistantFactice);
    $contact = Contact::factory()->create(['prenom' => 'Marie', 'email' => 'marie@exemple.be']);

    $corps = Livewire::test(FicheDetail::class, ['contact' => $contact])->call('redigerProspection')->get('prospectionCorps');
    $contact->refresh();
    expect($corps)->toContain("Envie de recevoir les nouveautés et des tips ? [S'inscrire à la newsletter](".route('newsletter.inscription', $contact->desinscription_jeton).')')
        ->toContain('[Se désinscrire](');

    auth()->logout();
    $this->get(route('newsletter.inscription', $contact->desinscription_jeton))->assertOk()->assertSee('Je m');
    expect($contact->fresh()->abonneNewsletter())->toBeFalse(); // ouvrir le lien ne suffit pas

    $this->post(route('newsletter.inscription.confirmer', $contact->desinscription_jeton))->assertOk()->assertSee('Merci Marie');
    $contact->refresh();
    expect($contact->abonneNewsletter())->toBeTrue();
    expect($contact->newsletter_source)->toBe('lien d’inscription d’un mail');

    // Abonnée : l'invitation n'est plus ajoutée.
    expect($contact->piedDesinscription())->not->toContain('newsletter');
});

it('reçoit les inscriptions du formulaire Kadence, sans recréer un contact existant', function () {
    Parametre::instance()->update(['newsletter_jeton' => str_repeat('a', 40)]);
    $existant = Contact::factory()->create(['prenom' => null, 'nom' => 'Dupont', 'email' => 'claire@exemple.be']);

    $this->post(route('webhooks.newsletter', str_repeat('b', 40)), ['email' => 'x@exemple.be'])->assertNotFound();

    $this->postJson(route('webhooks.newsletter', str_repeat('a', 40)), ['Prénom' => 'Sophie', 'Nom' => 'Lambert', 'E-mail' => 'Sophie@Exemple.be', 'Accepte' => 'Oui'])
        ->assertOk();
    $sophie = Contact::where('email', 'sophie@exemple.be')->sole();
    expect($sophie->nomComplet())->toBe('Sophie Lambert');
    expect($sophie->origine)->toBe('newsletter');
    expect($sophie->abonneNewsletter())->toBeTrue();
    expect($sophie->newsletter_source)->toBe('formulaire du site');

    $this->post(route('webhooks.newsletter', str_repeat('a', 40)), ['fields' => [
        ['label' => 'Votre nom', 'value' => 'Claire Dupont'],
        ['label' => 'Votre e-mail', 'value' => 'CLAIRE@exemple.be'],
    ]])->assertOk();
    expect(Contact::where('email', 'claire@exemple.be')->count())->toBe(1);
    expect($existant->fresh()->abonneNewsletter())->toBeTrue();
    expect($existant->fresh()->prenom)->toBe('Claire');

    $this->post(route('webhooks.newsletter', str_repeat('a', 40)), ['message' => 'Bonjour'])->assertStatus(422);
});

it('devine les champs e-mail, prénom et nom quels que soient leurs libellés', function (array $champs, array $attendu) {
    expect(WebhookNewsletterController::lire(WebhookNewsletterController::aplatir($champs)))->toBe($attendu);
})->with([
    'anglais' => [['first_name' => 'Anna', 'last_name' => 'Smith', 'your-email' => 'anna@x.be'], ['anna@x.be', 'Anna', 'Smith']],
    'nom complet' => [['Name' => 'Paul Van den Berg', 'Email' => 'paul@x.be'], ['paul@x.be', 'Paul', 'Van den Berg']],
    'e-mail seul' => [['field_1' => 'lea@x.be'], ['lea@x.be', null, null]],
]);

it('inscrit et désinscrit depuis la fiche, et filtre les abonnés dans le carnet', function () {
    $this->actingAs(User::factory()->create());
    $abonne = Contact::factory()->create(['prenom' => 'Abo', 'nom' => 'Nné']);
    $autre = Contact::factory()->create(['prenom' => 'Pas', 'nom' => 'Abonné']);

    Livewire::test(FicheDetail::class, ['contact' => $abonne])
        ->call('inscrireNewsletter')
        ->assertHasErrors(['newsletterSource'])
        ->set('newsletterSource', 'demandé au salon')
        ->call('inscrireNewsletter')
        ->assertSee('Abonné(e)');
    expect($abonne->fresh()->newsletter_source)->toBe('demandé au salon');

    Livewire::test(Liste::class)->call('reinitialiserFiltres')->set('newsletter', 'abonnes')
        ->assertSee('Abo Nné')->assertDontSee('Pas Abonné');

    Livewire::test(FicheDetail::class, ['contact' => $abonne->fresh()])->call('desinscrireNewsletter')->assertSee('Désinscrit(e)');
    expect($abonne->fresh()->abonneNewsletter())->toBeFalse();
    expect($abonne->fresh()->ne_plus_contacter)->toBeFalse();
    expect(Activite::where('contact_id', $abonne->id)->pluck('titre')->all())->toBe(['Inscription à la newsletter', 'Désinscription de la newsletter']);

    // Désinscrite : plus d'invitation à la newsletter au bas des mails.
    expect($abonne->fresh()->piedDesinscription())->not->toContain('newsletter');
});

it('donne l’adresse à coller dans Kadence', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Newsletter::class)
        ->assertSee('Créer l')
        ->call('generer')
        ->assertSee(route('webhooks.newsletter', Parametre::instance()->fresh()->newsletter_jeton));
});
