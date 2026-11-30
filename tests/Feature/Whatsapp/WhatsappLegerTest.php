<?php

use App\Livewire\Assistant\Brief;
use App\Livewire\Contacts\FicheDetail;
use App\Livewire\Prospection\Encarts;
use App\Models\Contact;
use App\Models\Email;
use App\Models\Encart;
use App\Models\EnvoiManuel;
use App\Models\MessageTelegram;
use App\Models\Parametre;
use App\Models\User;
use App\Services\Relances\CalculRelances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function encartAura(array $attributs = []): Encart
{
    return Encart::create(array_merge([
        'nom' => 'Aura & Chakras',
        'texte' => "Bonjour {prenom},\n\nUne journée pour apprendre à prendre soin de son énergie.",
        'lien_libelle' => 'Voir le programme',
        'lien_url' => 'https://homeharmony.be/nettoyage-aura-chakras/',
        'message_entree' => 'Bonjour, je voudrais le programme Aura & Chakras',
    ], $attributs));
}

function mailEnvoyeLe(Contact $c, string $direction, Carbon $date): void
{
    Email::create([
        'contact_id' => $c->id, 'direction' => $direction,
        'de' => 'l@exemple.be', 'a' => 'c@exemple.be', 'objet' => 'Journée aura', 'extrait' => '…',
        'date_email' => $date, 'message_id' => uniqid('m', true), 'boite' => 'l@exemple.be',
    ]);
}

// --- Encarts ------------------------------------------------------------------

it('crée un encart avec image, et donne ses liens d’entrée WhatsApp et Telegram', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    Parametre::instance()->update(['telegram_robot' => 'laurence_prana_bot']);

    Livewire::test(Encarts::class)
        ->set('whatsappNumero', '0470 12 34 56')
        ->call('enregistrerNumero')
        ->assertHasNoErrors()
        ->call('nouveau')
        ->set('nom', 'Aura & Chakras')
        ->set('texte', 'Bonjour {prenom}, une journée pour vous.')
        ->set('lienUrl', 'http://pas-securise.be')
        ->set('lienLibelle', 'Voir le programme')
        ->call('enregistrer')
        ->assertHasErrors(['lienUrl'])
        ->set('lienUrl', 'https://homeharmony.be/nettoyage-aura-chakras/')
        ->set('messageEntree', 'Je voudrais le programme')
        ->set('image', UploadedFile::fake()->image('aura.jpg', 800, 800))
        ->call('enregistrer')
        ->assertHasNoErrors()
        ->assertSee('Aura &amp; Chakras', false);

    $encart = Encart::sole();
    expect($encart->code)->toBe('aura-chakras');
    Storage::disk('local')->assertExists($encart->image);
    expect($encart->lienEntreeWhatsapp())->toBe('https://wa.me/32470123456?text=Je%20voudrais%20le%20programme');
    expect($encart->lienEntreeTelegram())->toBe('https://t.me/laurence_prana_bot?start=e_aura-chakras');
    expect($encart->texteWhatsapp(null))->toBe("Bonjour, une journée pour vous.\n\nVoir le programme : https://homeharmony.be/nettoyage-aura-chakras/");

    // L'image n'est servie qu'à la personne connectée.
    $this->get(route('encarts.image', $encart))->assertOk();
    auth()->logout();
    $this->get(route('encarts.image', $encart))->assertRedirect(route('login'));
});

it('duplique et archive un encart', function () {
    $this->actingAs(User::factory()->create());
    $encart = encartAura();

    Livewire::test(Encarts::class)
        ->call('dupliquer', $encart->id)
        ->assertSet('nom', 'Aura & Chakras (copie)')
        ->call('archiver', $encart->id);

    expect(Encart::actifs()->pluck('nom')->all())->toBe(['Aura & Chakras (copie)']);
    expect(Encart::where('nom', 'Aura & Chakras (copie)')->value('code'))->toBe('aura-chakras-copie');
});

// --- Fiche contact ------------------------------------------------------------

it('prépare un message WhatsApp depuis un encart et note l’envoi sur la fiche', function () {
    $this->actingAs(User::factory()->create());
    $encart = encartAura();
    $contact = Contact::factory()->create(['prenom' => 'Claire', 'telephone' => '0470 11 22 33', 'adresse_pays' => 'BE']);

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->assertSee('Ouvrir WhatsApp avec ce texte')
        ->set('waEncartId', (string) $encart->id)
        ->assertSet('waTexte', "Bonjour Claire,\n\nUne journée pour apprendre à prendre soin de son énergie.\n\nVoir le programme : https://homeharmony.be/nettoyage-aura-chakras/")
        ->call('noterEnvoiManuel', 'whatsapp')
        ->assertSee('Noté : WhatsApp : Aura &amp; Chakras', false);

    $envoi = EnvoiManuel::sole();
    expect($envoi->contact_id)->toBe($contact->id);
    expect($envoi->encart_id)->toBe($encart->id);
    expect($envoi->texte)->toContain('Bonjour Claire');
});

it('n’affiche plus WhatsApp pour un contact qui ne veut plus de messages', function () {
    $this->actingAs(User::factory()->create());
    $contact = Contact::factory()->create(['telephone' => '0470 11 22 33']);

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->call('arreterWhatsapp')
        ->assertDontSee('Ouvrir WhatsApp avec ce texte')
        ->assertSee('ne souhaite plus de messages WhatsApp')
        ->call('reprendreWhatsapp')
        ->assertSee('Ouvrir WhatsApp avec ce texte');
});

it('enregistre l’accord WhatsApp et l’encart par lequel le contact est arrivé', function () {
    $this->actingAs(User::factory()->create());
    $encart = encartAura();
    $contact = Contact::factory()->create();

    Livewire::test(FicheDetail::class, ['contact' => $contact])
        ->set('accordSource', 'M’a écrit après la pub')
        ->set('accordLe', '2026-11-30')
        ->set('encartEntreeId', (string) $encart->id)
        ->call('enregistrerSuiviWhatsapp')
        ->assertHasNoErrors();

    $contact->refresh();
    expect($contact->whatsapp_accord_source)->toBe('M’a écrit après la pub');
    expect($contact->whatsapp_accord_le->toDateString())->toBe('2026-11-30');
    expect($contact->encart_entree_id)->toBe($encart->id);
});

// --- Relances -----------------------------------------------------------------

it('compte les envois WhatsApp et vocaux dans les relances', function () {
    $encart = encartAura();

    // Mail envoyé il y a 20 jours, puis WhatsApp il y a 10 jours : à relancer, 2 envois sans réponse.
    $claire = Contact::factory()->create(['prenom' => 'Claire', 'nom' => 'Martin']);
    mailEnvoyeLe($claire, Email::DIRECTION_SORTANT, now()->subDays(20));
    EnvoiManuel::create(['contact_id' => $claire->id, 'canal' => 'whatsapp', 'encart_id' => $encart->id, 'envoye_le' => now()->subDays(10)]);

    // Contact seulement relancé par vocal Instagram il y a 8 jours, sans mail.
    $paul = Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Leroy']);
    EnvoiManuel::create(['contact_id' => $paul->id, 'canal' => 'instagram', 'vocal' => true, 'envoye_le' => now()->subDays(8)]);

    // A écrit, et Laurence a répondu sur WhatsApp hier : plus de réponse due, pas encore à relancer.
    $lea = Contact::factory()->create(['prenom' => 'Léa', 'nom' => 'Dubois']);
    mailEnvoyeLe($lea, Email::DIRECTION_ENTRANT, now()->subDays(3));
    EnvoiManuel::create(['contact_id' => $lea->id, 'canal' => 'whatsapp', 'envoye_le' => now()->subDay()]);

    $calc = new CalculRelances(5);
    $relances = $calc->aRelancer()->keyBy(fn ($l) => $l['contact']->id);

    expect($relances->keys()->sort()->values()->all())->toBe(collect([$claire->id, $paul->id])->sort()->values()->all());
    expect($relances[$claire->id]['libelle'])->toBe('WhatsApp : Aura & Chakras');
    expect($relances[$claire->id]['envois'])->toBe(2);
    expect($relances[$paul->id]['libelle'])->toBe('Vocal sur Instagram');
    expect($calc->reponsesDues()->pluck('contact.id')->all())->not->toContain($lea->id);
});

it('prépare un WhatsApp depuis « À relancer » et note l’envoi, qui repousse la relance', function () {
    $this->actingAs(User::factory()->create());
    $encart = encartAura();
    $claire = Contact::factory()->create(['prenom' => 'Claire', 'nom' => 'Martin', 'telephone' => '0470 11 22 33', 'instagram' => null, 'linkedin' => null]);
    mailEnvoyeLe($claire, Email::DIRECTION_SORTANT, now()->subDays(10));

    Livewire::test(Brief::class)
        ->assertSeeHtml('preparerWhatsapp('.$claire->id.')')
        ->call('preparerWhatsapp', $claire->id)
        ->assertSee('WhatsApp pour Claire Martin')
        ->set('waEncartId', (string) $encart->id)
        ->call('noterEnvoiManuel', 'whatsapp')
        ->assertSee('Noté : WhatsApp : Aura &amp; Chakras', false)
        ->assertSet('relanceContactId', null)
        ->assertDontSeeHtml('preparerWhatsapp('.$claire->id.')');

    expect(EnvoiManuel::where('contact_id', $claire->id)->sole()->texte)->toContain('Bonjour Claire');
});

it('note un vocal envoyé depuis le panneau du vocal de relance', function () {
    $this->actingAs(User::factory()->create());
    app()->instance(\App\Services\IA\AssistantIA::class, new \App\Services\IA\AssistantFactice);
    $paul = Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Leroy', 'instagram' => '@paul', 'telephone' => null, 'linkedin' => null]);
    mailEnvoyeLe($paul, Email::DIRECTION_SORTANT, now()->subDays(10));

    Livewire::test(Brief::class)
        ->call('preparerVocal', $paul->id)
        ->assertSee('Vocal envoyé sur Instagram')
        ->call('noterEnvoiManuel', 'instagram', true);

    $envoi = EnvoiManuel::sole();
    expect($envoi->vocal)->toBeTrue();
    expect($envoi->canal)->toBe('instagram');
});

// --- Telegram : lien d'entrée ---------------------------------------------------

function robotEncarts(): void
{
    Parametre::instance()->update([
        'telegram_jeton' => '123456789:AAHabcdefghijklmnopqrstuvwxyz012345', 'telegram_secret' => 'secret-encart', 'telegram_robot' => 'laurence_prana_bot',
        'telegram_branchement' => \App\Services\Telegram\ClientTelegram::VERSION_BRANCHEMENT,
    ]);
}

function startEncart(string $parametre, array $from = [])
{
    return test()->postJson(route('webhooks.telegram'), ['update_id' => 1, 'message' => [
        'message_id' => 42,
        'chat' => ['id' => 777001, 'type' => 'private'],
        'from' => array_merge(['id' => 777001, 'first_name' => 'Sophie', 'last_name' => 'Lambert', 'username' => 'sophie_l'], $from),
        'text' => '/start '.$parametre,
    ]], ['X-Telegram-Bot-Api-Secret-Token' => 'secret-encart']);
}

it('crée la fiche et envoie l’encart quand quelqu’un ouvre le lien d’entrée Telegram', function () {
    robotEncarts();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]])]);
    $encart = encartAura();

    startEncart('e_'.$encart->code)->assertOk();

    $contact = Contact::where('telegram_id', '777001')->sole();
    expect($contact->prenom)->toBe('Sophie');
    expect($contact->nom)->toBe('Lambert');
    expect($contact->encart_entree_id)->toBe($encart->id);
    expect(MessageTelegram::where('contact_id', $contact->id)->value('texte'))->toBe('A demandé « Aura & Chakras » (lien d’entrée)');

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/sendMessage')
        && str_starts_with($req['text'], "Bonjour Sophie,\n\nUne journée")
        && $req['reply_markup']['inline_keyboard'][0][0]['url'] === 'https://homeharmony.be/nettoyage-aura-chakras/');

    // Le même compte qui revient : pas de seconde fiche.
    startEncart('e_'.$encart->code)->assertOk();
    expect(Contact::where('telegram_id', '777001')->count())->toBe(1);
});

it('envoie l’image de l’encart en photo avec sa légende et son bouton', function () {
    Storage::fake('local');
    robotEncarts();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]])]);
    Storage::disk('local')->put('encarts/aura.jpg', 'image');
    $encart = encartAura(['image' => 'encarts/aura.jpg']);

    startEncart('e_'.$encart->code)->assertOk();

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/sendPhoto') && $req->isMultipart());
    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/sendMessage'));
});

it('ignore le lien d’un encart archivé et garde l’accueil habituel', function () {
    robotEncarts();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]])]);
    $encart = encartAura(['archive_le' => now()]);

    startEncart('e_'.$encart->code)->assertOk();

    expect(Contact::where('telegram_id', '777001')->exists())->toBeFalse();
    Http::assertSent(fn ($req) => str_contains((string) $req['text'], 'Partager mon numéro'));
});

// --- Session : dernier WhatsApp des inscrits -------------------------------------

it('affiche la date du dernier message WhatsApp sur la ligne de chaque inscrit', function () {
    $this->actingAs(User::factory()->create());
    $seance = \App\Models\Seance::create(['titre' => 'Journée aura', 'capacite' => 10]);

    $claire = Contact::factory()->create(['prenom' => 'Claire', 'nom' => 'Martin']);
    $paul = Contact::factory()->create(['prenom' => 'Paul', 'nom' => 'Leroy']);
    $lea = Contact::factory()->create(['prenom' => 'Léa', 'nom' => 'Dubois']);
    foreach ([$claire, $paul, $lea] as $c) {
        $seance->inscrire($c);
    }

    // Claire : envoi noté le 20/11, discussion importée jusqu'au 25/11 → 25/11.
    EnvoiManuel::create(['contact_id' => $claire->id, 'canal' => 'whatsapp', 'envoye_le' => Carbon::create(2026, 11, 20, 10)]);
    \App\Models\Activite::create(['titre' => 'Échange WhatsApp du 02/11/2026 au 25/11/2026', 'type' => 'note', 'contact_id' => $claire->id, 'terminee_at' => now()]);
    // Paul : seulement un envoi noté.
    EnvoiManuel::create(['contact_id' => $paul->id, 'canal' => 'whatsapp', 'envoye_le' => Carbon::create(2026, 11, 18, 9)]);
    // Léa : rien sur WhatsApp (un vocal Instagram ne compte pas).
    EnvoiManuel::create(['contact_id' => $lea->id, 'canal' => 'instagram', 'vocal' => true, 'envoye_le' => Carbon::create(2026, 11, 19, 9)]);

    $derniers = Contact::derniersWhatsapp([$claire->id, $paul->id, $lea->id]);
    expect($derniers[$claire->id]['date']->format('d/m/Y'))->toBe('25/11/2026');
    expect($derniers[$paul->id]['date']->format('d/m/Y'))->toBe('18/11/2026');
    expect($derniers)->not->toHaveKey($lea->id);

    Livewire::test(\App\Livewire\Sessions\Fiche::class, ['seance' => $seance])
        ->assertSee('💬 25/11/2026')
        ->assertSee('💬 18/11/2026')
        ->assertDontSee('19/11/2026')
        ->assertSee('Aucun message WhatsApp noté ni importé');
});

it('reprend les messages WhatsApp envoyés depuis les pages de la session', function () {
    $this->actingAs(User::factory()->create());
    $seance = \App\Models\Seance::create(['titre' => 'AURA &CHAKRA', 'capacite' => 10]);
    $aude = Contact::factory()->create(['prenom' => 'Aude', 'nom' => 'Vanhee', 'telephone' => '0470 11 22 33']);
    $nelly = Contact::factory()->create(['prenom' => 'Nelly', 'nom' => 'Navarro', 'telephone' => '0470 44 55 66']);
    $edith = Contact::factory()->create(['prenom' => 'Édith', 'nom' => 'Bessaï']);
    foreach ([$aude, $nelly, $edith] as $c) {
        $seance->inscrire($c);
    }

    // « Message aux inscrits » : ouvert dans WhatsApp pour Aude.
    Carbon::setTestNow(Carbon::create(2026, 11, 28, 10));
    Livewire::test(\App\Livewire\Sessions\MessageInscrits::class, ['seance' => $seance])
        ->set('message', 'Bonjour {prenom}')
        ->call('marquerEnvoye', $aude->id);

    // Suivi d'une autre session envoyé par WhatsApp à Nelly, et un suivi par mail à Édith.
    Carbon::setTestNow(Carbon::create(2026, 11, 29, 10));
    \App\Models\Activite::create(['titre' => 'Suivi envoyé : Atelier '.\App\Models\Activite::SUFFIXE_WHATSAPP, 'type' => 'email', 'contact_id' => $nelly->id, 'terminee_at' => now()]);
    \App\Models\Activite::create(['titre' => 'Suivi envoyé : Atelier', 'type' => 'email', 'contact_id' => $edith->id, 'terminee_at' => now()]);
    Carbon::setTestNow();

    $derniers = Contact::derniersWhatsapp([$aude->id, $nelly->id, $edith->id]);
    expect($derniers[$aude->id]['date']->format('d/m/Y'))->toBe('28/11/2026');
    expect($derniers[$nelly->id]['date']->format('d/m/Y'))->toBe('29/11/2026');
    expect($derniers)->not->toHaveKey($edith->id);

    Livewire::test(\App\Livewire\Sessions\Fiche::class, ['seance' => $seance])
        ->assertSee('💬 28/11/2026')
        ->assertSee('💬 29/11/2026');
});

it('indique « (WhatsApp) » dans la trace quand le message est parti par WhatsApp', function () {
    $this->actingAs(User::factory()->create());
    $seance = \App\Models\Seance::create(['titre' => 'Journée', 'capacite' => 10, 'date_debut' => now()->subDays(2)]);
    $marie = Contact::factory()->create(['prenom' => 'Marie', 'telephone' => '0470 11 22 33']);
    $ins = $seance->inscrire($marie);

    Livewire::test(\App\Livewire\Sessions\Suivi::class, ['seance' => $seance])
        ->call('preparer', $ins->id)
        ->set('canalEnvoi', 'whatsapp')
        ->call('marquerEnvoye');

    expect(\App\Models\Activite::where('contact_id', $marie->id)->where('titre', 'Suivi envoyé : Journée (WhatsApp)')->exists())->toBeTrue();
    expect(Contact::derniersWhatsapp([$marie->id]))->toHaveKey($marie->id);
});
