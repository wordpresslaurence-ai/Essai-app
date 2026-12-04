<?php

use App\Models\Activite;
use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\Email;
use App\Services\Email\LecteurFactice;
use App\Services\Email\MessageEmail;
use App\Services\Email\SynchronisationEmails;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const BOITE = 'laurencehomeharmony@gmail.com';

beforeEach(function () {
    $this->boite = BoiteEmail::factory()->create(['email' => BOITE]);
});

function recu(string $id, string $de, array $a, string $objet = 'Bonjour'): MessageEmail
{
    return new MessageEmail($id, $de, $a, $objet, 'Texte', Carbon::parse('2026-06-01 10:00'));
}

function sync(array $messages): App\Services\Email\ResultatSynchronisation
{
    return (new SynchronisationEmails(new LecteurFactice($messages)))->executer();
}

it('rattache un mail entrant au bon contact et le marque entrant', function () {
    $contact = Contact::factory()->create(['email' => 'client@example.com']);

    $r = sync([recu('m1', 'client@example.com', [BOITE])]);

    expect($r->emailsImportes)->toBe(1);
    $email = Email::first();
    expect($email->contact_id)->toBe($contact->id);
    expect($email->direction)->toBe(Email::DIRECTION_ENTRANT);
    expect($email->boite_email_id)->toBe($this->boite->id);
});

it('marque sortant un mail envoyé depuis la boîte', function () {
    Contact::factory()->create(['email' => 'client@example.com']);

    sync([recu('m2', BOITE, ['client@example.com'])]);

    expect(Email::first()->direction)->toBe(Email::DIRECTION_SORTANT);
});

it('ne crée pas de doublon pour le même message', function () {
    Contact::factory()->create(['email' => 'client@example.com']);
    $msg = recu('m3', 'client@example.com', [BOITE]);

    sync([$msg]);

    // On force le message à être re-vu (comme un chevauchement de fenêtre de synchro).
    // Écriture directe en base (le modèle en mémoire est périmé après le 1er passage).
    BoiteEmail::whereKey($this->boite->id)->update(['derniere_synchro_at' => null]);
    $r = sync([$msg]); // deuxième passage avec le même message_id

    expect(Email::count())->toBe(1);  // pas de doublon
    expect($r->ignores)->toBe(1);     // message re-vu mais ignoré (déjà présent)
    expect($r->emailsImportes)->toBe(0);
});

it('détaille les mails rattachés (qui / objet / sens)', function () {
    Contact::factory()->create(['nom' => 'Durand', 'prenom' => 'Marie', 'email' => 'client@example.com']);

    $r = sync([recu('d1', 'client@example.com', [BOITE], 'Demande de devis')]);

    expect($r->imports)->toHaveCount(1);
    expect($r->imports[0]['nom'])->toBe('Marie Durand');
    expect($r->imports[0]['objet'])->toBe('Demande de devis');
    expect($r->imports[0]['direction'])->toBe('entrant');
});

it('détaille les prospects à créer', function () {
    $r = sync([recu('p1', 'inconnu@example.com', [BOITE], 'Bonjour')]);

    expect($r->prospects)->toHaveCount(1);
    expect($r->prospects[0]['adresse'])->toBe('inconnu@example.com');
});

it('crée une tâche « créer le prospect » pour un expéditeur inconnu', function () {
    $r = sync([recu('m4', 'inconnu@example.com', [BOITE], 'Demande d’info')]);

    expect($r->emailsImportes)->toBe(0);
    expect($r->tachesCreees)->toBe(1);
    $tache = Activite::where('type', Activite::TYPE_TACHE)->first();
    expect($tache->contact_id)->toBeNull();
    expect($tache->titre)->toContain('inconnu@example.com');
});

it('ne crée pas deux fois la tâche pour la même adresse inconnue', function () {
    sync([recu('m5', 'inconnu@example.com', [BOITE])]);
    $r = sync([recu('m6', 'inconnu@example.com', [BOITE])]);

    expect(Activite::where('type', Activite::TYPE_TACHE)->count())->toBe(1);
    expect($r->tachesCreees)->toBe(0);
});

it('rattache un mail venu d’une adresse secondaire au bon contact (pas de prospect)', function () {
    $contact = Contact::factory()->create(['email' => 'principal@example.com']);
    $contact->adressesEmail()->create(['adresse' => 'perso@example.com']);

    $r = sync([recu('s1', 'perso@example.com', [BOITE])]);

    expect($r->emailsImportes)->toBe(1);
    expect($r->tachesCreees)->toBe(0); // reconnu : aucune tâche « créer le prospect »
    expect(Email::first()->contact_id)->toBe($contact->id);
});

it('met à jour la date de dernière synchronisation de la boîte', function () {
    expect($this->boite->derniere_synchro_at)->toBeNull();
    sync([]);
    expect($this->boite->fresh()->derniere_synchro_at)->not->toBeNull();
});

it('lit plusieurs boîtes et déduplique entre elles', function () {
    $hostinger = BoiteEmail::factory()->hostinger()->create(['email' => 'laurence@homeharmony.be']);
    Contact::factory()->create(['email' => 'client@example.com']);

    $msgGmail = recu('g1', 'client@example.com', [BOITE]);
    $msgHostinger = recu('h1', 'client@example.com', ['laurence@homeharmony.be']);
    $partage = recu('partage', 'client@example.com', [BOITE]); // présent dans les 2 boîtes

    $lecteur = new LecteurFactice(parBoite: [
        BOITE => [$msgGmail, $partage],
        'laurence@homeharmony.be' => [$msgHostinger, $partage],
    ]);

    $r = (new SynchronisationEmails($lecteur))->executer();

    expect($r->boitesLues)->toBe(2);
    expect($r->emailsImportes)->toBe(3); // g1 + h1 + partage (une seule fois)
    expect(Email::count())->toBe(3);
    expect(Email::where('message_id', 'partage')->count())->toBe(1);
});

it('rattache sans filtrer par pôle (« ne rien rater »)', function () {
    // La boîte appartient à un pôle, mais le contact est dans un AUTRE pôle.
    $poleBoite = App\Models\Pole::create(['nom' => 'Prana']);
    $this->boite->update(['pole_id' => $poleBoite->id]);

    $autrePole = App\Models\Pole::create(['nom' => 'Digital']);
    $cat = App\Models\Categorie::create(['pole_id' => $autrePole->id, 'nom' => 'Sites']);
    $contact = Contact::factory()->create(['email' => 'client@example.com', 'categorie_id' => $cat->id]);

    $r = sync([recu('x1', 'client@example.com', [BOITE])]);

    expect($r->emailsImportes)->toBe(1);
    expect(Email::first()->contact_id)->toBe($contact->id);
});

it('stocke le corps du mail dans la tâche « créer le prospect »', function () {
    $msg = new MessageEmail('b1', 'inconnu@example.com', [BOITE], 'Bonjour', 'Je suis Jean, prof de yoga.', Carbon::parse('2026-06-01 10:00'));

    sync([$msg]);

    $tache = Activite::where('type', Activite::TYPE_TACHE)->first();
    expect($tache)->not->toBeNull();
    expect($tache->notes)->toContain('Je suis Jean');
});

it('tronque un identifiant de fil trop long (évite « data too long »)', function () {
    Contact::factory()->create(['email' => 'client@example.com']);
    $longFil = '<'.str_repeat('a', 400).'@x>';
    $msg = new MessageEmail('fil1', 'client@example.com', [BOITE], 'Sujet', 'Texte', Carbon::parse('2026-06-01 10:00'), $longFil);

    sync([$msg]);

    $email = Email::first();
    expect($email)->not->toBeNull();
    expect(mb_strlen((string) $email->fil_id))->toBeLessThanOrEqual(255);
});

it('corrige la date d’un mail déjà importé si elle a changé (ancien bug de fuseau)', function () {
    Contact::factory()->create(['email' => 'client@example.com']);
    $msg = recu('m-tz', 'client@example.com', [BOITE]); // date 2026-06-01 10:00

    sync([$msg]);

    // On simule une date stockée erronée (décalage de fuseau de l'ancien bug).
    Email::where('message_id', 'm-tz')->update(['date_email' => '2026-06-01 08:00:00']);
    BoiteEmail::whereKey($this->boite->id)->update(['derniere_synchro_at' => null]);

    sync([$msg]); // re-vu : doit remettre la bonne date

    expect(Email::count())->toBe(1);
    expect(Email::first()->date_email->format('Y-m-d H:i'))->toBe('2026-06-01 10:00');
});

it('classe comme envoyé un mail trouvé dans un dossier d’envoi, même écrit depuis un alias', function () {
    $boite = App\Models\BoiteEmail::factory()->create(['email' => 'laurence@creasitewp.com', 'active' => true]);
    $contact = App\Models\Contact::factory()->create(['email' => 'client@exemple.be']);
    $this->app->bind(App\Services\Email\LecteurEmails::class, fn () => new App\Services\Email\LecteurFactice([
        new App\Services\Email\MessageEmail(messageId: '<alias@x>', expediteur: 'contact@creasitewp.com', destinataires: ['client@exemple.be'],
            objet: 'Votre devis', texte: 'Bonjour', date: now()->subDay(), envoye: true),
    ]));

    app(App\Services\Email\SynchronisationEmails::class)->executer();

    expect(App\Models\Email::sole()->direction)->toBe(App\Models\Email::DIRECTION_SORTANT);
    expect(App\Models\Email::sole()->contact_id)->toBe($contact->id);
});

it('montre les dossiers lus au test de la boîte et permet de relire 90 jours', function () {
    $this->actingAs(App\Models\User::factory()->create());
    $boite = App\Models\BoiteEmail::factory()->create(['email' => 'laurence@creasitewp.com', 'active' => true, 'derniere_synchro_at' => now()]);
    $this->app->bind(App\Services\Email\LecteurEmails::class, fn () => new App\Services\Email\LecteurFactice([
        new App\Services\Email\MessageEmail(messageId: '<a@x>', expediteur: 'client@exemple.be', destinataires: ['laurence@creasitewp.com'],
            objet: 'Question', texte: '…', date: now()->subDays(3)),
    ]));

    Livewire\Livewire::test(App\Livewire\Reglages\BoitesEmail::class)
        ->call('tester', $boite->id)
        ->assertSee('Dossiers lus')
        ->assertSee('INBOX.Sent')
        ->assertSee('est vide sur 30 jours')
        ->call('relire', $boite->id)
        ->assertSee('relira les 90 derniers jours');

    expect($boite->fresh()->derniere_synchro_at)->toBeNull();
});

it('explique, au test de la boîte, ce que le CRM fait des derniers mails envoyés', function () {
    $this->actingAs(App\Models\User::factory()->create());
    $boite = App\Models\BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true, 'derniere_synchro_at' => now()->subHour()]);
    $marie = App\Models\Contact::factory()->create(['prenom' => 'Marie', 'nom' => 'Durand', 'email' => 'marie@exemple.be']);
    $paul = App\Models\Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Petit', 'email' => 'Paul@Exemple.be']);
    App\Models\Email::create(['contact_id' => $marie->id, 'direction' => 'sortant', 'de' => 'laurence@homeharmony.be', 'a' => 'marie@exemple.be',
        'objet' => 'Journée aura', 'date_email' => now()->subDays(2), 'message_id' => '<importe@x>', 'boite' => 'laurence@homeharmony.be']);

    $envoye = fn (string $id, string $a, $date) => new App\Services\Email\MessageEmail(messageId: $id, expediteur: 'laurence@homeharmony.be',
        destinataires: [$a], objet: 'Journée aura', texte: null, date: $date, envoye: true);
    $this->app->bind(App\Services\Email\LecteurEmails::class, fn () => new App\Services\Email\LecteurFactice([
        $envoye('<importe@x>', 'marie@exemple.be', now()->subDays(2)),
        $envoye('<nouveau@x>', 'paul@exemple.be', now()->subMinutes(10)),
        $envoye('<ancien@x>', 'paul@exemple.be', now()->subDays(5)),
        $envoye('<inconnu@x>', 'contact@cubanohair.fr', now()->subMinutes(5)),
    ]));

    $page = Livewire\Livewire::test(App\Livewire\Reglages\BoitesEmail::class)->call('tester', $boite->id);
    $statuts = collect($page->get('derniersEnvoyes'))->pluck('statut', 'a');

    expect($statuts['marie@exemple.be'])->toBe('Importé ✓ sur la fiche de Marie Durand');
    expect($statuts['contact@cubanohair.fr'])->toStartWith('Aucune fiche avec l’adresse contact@cubanohair.fr');
    expect(collect($page->get('derniersEnvoyes'))->where('a', 'paul@exemple.be')->pluck('statut')->all())->toBe([
        'Pas encore importé : sera rattaché à Paul Petit à la prochaine synchronisation',
        'Pas importé : plus ancien que la dernière synchronisation. Utilise « Relire 90 jours », puis synchronise (fiche de Paul Petit)',
    ]);
    $page->assertSee('Tes derniers mails envoyés');
});
