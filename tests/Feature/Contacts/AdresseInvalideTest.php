<?php

use App\Livewire\Assistant\Brief;
use App\Livewire\Contacts\FicheDetail;
use App\Livewire\Contacts\ImportCsv;
use App\Models\Activite;
use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\User;
use App\Services\Email\AvisNonRemise;
use App\Services\Email\LecteurFactice;
use App\Services\Email\MessageEmail;
use App\Services\Email\SynchronisationEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function avis(string $objet, string $texte, string $de = 'MAILER-DAEMON@mail.hostinger.com'): MessageEmail
{
    return new MessageEmail(
        messageId: uniqid('avis', true).'@hostinger',
        expediteur: $de,
        destinataires: ['laurence@homeharmony.be'],
        objet: $objet,
        texte: $texte,
        date: Carbon::create(2026, 12, 3, 11, 11),
    );
}

it('reconnaît l’avis « 550 NXDOMAIN » et marque l’adresse du contact invalide', function () {
    $this->actingAs(User::factory()->create());
    BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true]);
    $cubano = Contact::factory()->create(['nom' => 'Cubano Hair', 'prenom' => null, 'email' => 'contact@cubanohair.fr']);

    $message = avis('Undelivered Mail Returned to Sender', "The message was received at Thu, 3 Dec 2026 11:11:22 +0000\nfrom laurence@homeharmony.be and addressed to contact@cubanohair.fr.\nStatus: 550 giving up after 2 attempts: NXDOMAIN\n\nThe message will be deleted from the queue.");
    $resultat = (new SynchronisationEmails(new LecteurFactice([$message])))->executer();

    $cubano->refresh();
    expect($cubano->email_invalide_le)->not->toBeNull();
    expect($cubano->email_invalide_raison)->toContain('550 giving up after 2 attempts: NXDOMAIN');
    expect($resultat->adressesInvalides)->toBe([['nom' => 'Cubano Hair', 'adresse' => 'contact@cubanohair.fr']]);
    expect($resultat->resume())->toContain('1 adresse(s) e-mail invalide(s)');

    // Pas de tâche « Créer le prospect : mailer-daemon@… », pas de mail « reçu » sur la fiche.
    expect(Activite::where('titre', 'like', 'Créer le prospect%')->count())->toBe(0);
    expect($cubano->emails()->count())->toBe(0);
    expect(Activite::where('contact_id', $cubano->id)->where('titre', 'like', 'Adresse e-mail invalide%')->count())->toBe(1);

    // Dans l'Assistant, jusqu'au « Vu » ; sur la fiche, une alerte.
    Livewire::test(Brief::class)
        ->assertSee('Adresses e-mail invalides')
        ->assertSee('Cubano Hair · contact@cubanohair.fr')
        ->call('emailInvalideVu', $cubano->id)
        ->assertDontSee('Cubano Hair · contact@cubanohair.fr');
    Livewire::test(FicheDetail::class, ['contact' => $cubano])->assertSee('Adresse e-mail invalide (contact@cubanohair.fr)');

    // Nouvelle adresse : l'alerte disparaît.
    $cubano->update(['email' => 'hello@cubano-hair.fr']);
    expect($cubano->fresh()->email_invalide_le)->toBeNull();
});

it('lit les autres formats d’avis et ignore un simple retard', function () {
    $postfix = avis('Undelivered Mail Returned to Sender', "This is the mail system at host mx.\n\n<marie@ancien-domaine.be>: host mx.ancien-domaine.be said: 550 5.1.1 User unknown");
    expect(AvisNonRemise::estUnAvis($postfix))->toBeTrue();
    expect(AvisNonRemise::estDefinitif($postfix))->toBeTrue();
    expect(AvisNonRemise::adresses($postfix, ['laurence@homeharmony.be']))->toBe(['marie@ancien-domaine.be']);

    $gmail = avis('Delivery Status Notification (Failure)', "Address not found\nYour message wasn't delivered to paul@exemple.be because the address couldn't be found.\n\nFinal-Recipient: rfc822; paul@exemple.be\nStatus: 5.1.1", 'mailer-daemon@googlemail.com');
    expect(AvisNonRemise::adresses($gmail))->toBe(['paul@exemple.be']);

    $retard = avis('Delivery Status Notification (Delay)', "Your message to lea@exemple.be has not yet been delivered. Gmail will retry for 46 more hours.\nFinal-Recipient: rfc822; lea@exemple.be\nStatus: 4.4.1", 'mailer-daemon@googlemail.com');
    expect(AvisNonRemise::estUnAvis($retard))->toBeTrue();
    expect(AvisNonRemise::estDefinitif($retard))->toBeFalse();

    $normal = new MessageEmail(messageId: 'n@x', expediteur: 'marie@exemple.be', destinataires: ['laurence@homeharmony.be'], objet: 'Re: votre proposition', texte: 'Merci, avec plaisir.', date: now());
    expect(AvisNonRemise::estUnAvis($normal))->toBeFalse();
});

it('signale à l’import CSV les adresses dont le domaine n’existe pas, et les marque invalides', function () {
    $this->actingAs(User::factory()->create());
    $csv = "nom;prenom;email\nCubano Hair;;contact@cubanohair-inexistant.fr\nDoriath;Coiffure;doriath@gmail.com\n";
    $fichier = UploadedFile::fake()->createWithContent('prospects.csv', $csv);

    $page = Livewire::test(ImportCsv::class)->set('fichier', $fichier);

    expect($page->instance()->domainesInexistants())->toBe([
        ['ligne' => 2, 'nom' => 'Cubano Hair', 'email' => 'contact@cubanohair-inexistant.fr', 'domaine' => 'cubanohair-inexistant.fr'],
    ]);
    $page->assertSee('1 adresse(s) e-mail dont le domaine n')
        ->call('importer')
        ->assertSee('1 adresse(s) e-mail marquée(s) invalide(s)');

    expect(Contact::where('nom', 'Cubano Hair')->sole()->email_invalide_raison)->toContain('cubanohair-inexistant.fr');
    expect(Contact::where('nom', 'Doriath')->sole()->email_invalide_le)->toBeNull();
});
