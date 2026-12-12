<?php

use App\Livewire\Assistant\Brief;
use App\Models\Contact;
use App\Models\Email;
use App\Models\User;
use App\Services\IA\AssistantFactice;
use App\Services\IA\AssistantIA;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function emailBrief(Contact $c, string $direction, string $date): void
{
    Email::create([
        'contact_id' => $c->id,
        'direction' => $direction,
        'de' => 'x@example.com', 'a' => 'y@example.com',
        'objet' => 'Sujet', 'extrait' => 'Aperçu',
        'date_email' => Carbon::parse($date),
        'message_id' => uniqid('m', true),
        'boite' => 'laurence@gmail.com',
    ]);
}

it('affiche les réponses dues et les contacts à relancer', function () {
    $marie = Contact::factory()->create(['nom' => 'Dubois', 'prenom' => 'Marie']);
    emailBrief($marie, Email::DIRECTION_ENTRANT, Carbon::now()->subDay()->toDateString());

    $thomas = Contact::factory()->create(['nom' => 'Lambert', 'prenom' => 'Thomas']);
    emailBrief($thomas, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString());

    Livewire::test(Brief::class)
        ->assertOk()
        ->assertSee('Marie Dubois')   // réponse due
        ->assertSee('Thomas Lambert'); // à relancer
});

it('génère des suggestions à la demande via l’assistant', function () {
    $this->app->bind(AssistantIA::class, fn () => new AssistantFactice(
        suggestions: ['Relancer Marie Dubois', 'Proposer une date de journée aura']
    ));

    Livewire::test(Brief::class)
        ->assertSet('suggestionsChargees', false)
        ->call('genererSuggestions')
        ->assertSet('suggestionsChargees', true)
        ->assertSee('Relancer Marie Dubois')
        ->assertSee('Proposer une date de journée aura');
});

it('exige une connexion pour accéder au brief', function () {
    auth()->logout();
    $this->get(route('assistant.brief'))->assertRedirect(route('login'));
});

it('crée une activité « Répondre » depuis le brief, sans doublon', function () {
    $marie = Contact::factory()->create(['nom' => 'Dubois', 'prenom' => 'Marie']);
    emailBrief($marie, Email::DIRECTION_ENTRANT, Carbon::now()->subDay()->toDateString());

    $c = Livewire::test(Brief::class);
    $c->call('creerActivite', $marie->id, 'repondre');

    expect(App\Models\Activite::where('contact_id', $marie->id)
        ->where('titre', 'Répondre à Marie Dubois')->count())->toBe(1);

    // Un second appel ne crée pas de doublon.
    $c->call('creerActivite', $marie->id, 'repondre');
    expect(App\Models\Activite::where('contact_id', $marie->id)
        ->where('titre', 'like', 'Répondre à %')->count())->toBe(1);
});

it('distingue les intentions « Répondre » et « Relancer » pour un même contact', function () {
    $contact = Contact::factory()->create(['nom' => 'Lambert', 'prenom' => 'Thomas']);

    $c = Livewire::test(Brief::class);
    $c->call('creerActivite', $contact->id, 'repondre');
    $c->call('creerActivite', $contact->id, 'relancer');

    expect(App\Models\Activite::where('contact_id', $contact->id)->count())->toBe(2);
});

it('affiche « Déjà dans tes activités » quand la tâche existe déjà', function () {
    $marie = Contact::factory()->create(['nom' => 'Dubois', 'prenom' => 'Marie']);
    emailBrief($marie, Email::DIRECTION_ENTRANT, Carbon::now()->subDay()->toDateString());
    App\Models\Activite::create([
        'titre' => 'Répondre à Marie Dubois', 'type' => App\Models\Activite::TYPE_TACHE,
        'contact_id' => $marie->id,
    ]);

    Livewire::test(Brief::class)->assertSee('✓ Activité');
});

it('clôture automatiquement une tâche « Répondre » quand le contact n\'est plus en réponse due', function () {
    $contact = Contact::factory()->create(); // aucun e-mail entrant -> pas de réponse due
    $tache = App\Models\Activite::create([
        'titre' => 'Répondre à '.$contact->nomComplet(),
        'type' => App\Models\Activite::TYPE_TACHE,
        'contact_id' => $contact->id,
    ]);

    Livewire::test(Brief::class); // mount -> clôture auto

    expect($tache->fresh()->terminee_at)->not->toBeNull();
});

it('ne clôture pas une tâche « Répondre » si le contact doit toujours une réponse', function () {
    $marie = Contact::factory()->create(['nom' => 'Dubois', 'prenom' => 'Marie']);
    emailBrief($marie, Email::DIRECTION_ENTRANT, Carbon::now()->subDay()->toDateString());
    $tache = App\Models\Activite::create([
        'titre' => 'Répondre à Marie Dubois', 'type' => App\Models\Activite::TYPE_TACHE, 'contact_id' => $marie->id,
    ]);

    Livewire::test(Brief::class);

    expect($tache->fresh()->terminee_at)->toBeNull();
});

it('affiche les opportunités qui stagnent et crée une relance', function () {
    $contact = Contact::factory()->create(['nom' => 'Durand', 'prenom' => 'Paul']);
    $opp = App\Models\Opportunite::create([
        'titre' => 'Refonte site', 'contact_id' => $contact->id, 'etape' => App\Models\Opportunite::ETAPE_QUALIFIE,
    ]);
    $opp->update(['etape_changee_le' => Carbon::now()->subDays(30)]);

    $c = Livewire::test(Brief::class)
        ->assertSee('Opportunités qui stagnent')
        ->assertSee('Refonte site')
        ->assertSeeHtml('href="'.route('pipeline.modifier', $opp).'"');

    $c->call('creerTacheOpportunite', $opp->id);

    expect(App\Models\Activite::where('opportunite_id', $opp->id)
        ->where('titre', 'like', 'Relancer l’opportunité%')->count())->toBe(1);

    // Pas de doublon.
    $c->call('creerTacheOpportunite', $opp->id);
    expect(App\Models\Activite::where('opportunite_id', $opp->id)->count())->toBe(1);
});

it('affiche les leads chauds à réveiller', function () {
    $c = Contact::factory()->create(['nom' => 'Noël', 'prenom' => 'Lucie', 'temperature' => 'chaud']);
    Contact::where('id', $c->id)->update(['created_at' => Carbon::now()->subDays(40)]);

    Livewire::test(Brief::class)
        ->assertSee('À réveiller')
        ->assertSee('Lucie Noël');
});

it('applique l\'échéance choisie à la tâche créée', function () {
    $marie = Contact::factory()->create(['nom' => 'Dubois', 'prenom' => 'Marie']);
    emailBrief($marie, Email::DIRECTION_ENTRANT, Carbon::now()->subDay()->toDateString());

    $date = Carbon::now()->addDays(3)->toDateString();

    Livewire::test(Brief::class)
        ->set('echeanceReponse', $date)
        ->call('creerActivite', $marie->id, 'repondre');

    $t = App\Models\Activite::where('contact_id', $marie->id)->where('titre', 'like', 'Répondre à %')->first();
    expect($t->echeance->toDateString())->toBe($date);
});

it('le digest « depuis hier » compte mails récents, prospects à créer et activités du jour', function () {
    $c = App\Models\Contact::factory()->create(['email' => 'client@x.be']);
    emailBrief($c, Email::DIRECTION_ENTRANT, Carbon::now()->subHours(3)->toDateTimeString()); // récent
    emailBrief($c, Email::DIRECTION_ENTRANT, Carbon::now()->subDays(10)->toDateTimeString()); // trop vieux

    App\Models\Activite::create(['titre' => 'Créer le prospect : inconnu@x.be', 'type' => App\Models\Activite::TYPE_TACHE]);
    App\Models\Activite::create(['titre' => 'Rappeler', 'type' => App\Models\Activite::TYPE_TACHE, 'echeance' => now()->toDateString()]);

    $digest = Livewire::test(Brief::class)->instance()->digest();

    expect($digest['mailsRecents'])->toBe(1);
    expect($digest['prospects'])->toBe(1);
    expect($digest['activites'])->toBeGreaterThanOrEqual(1);
});

it('sépare les mails à relancer des opportunités qui stagnent dans les chiffres du haut', function () {
    $thomas = App\Models\Contact::factory()->create(['nom' => 'Lambert', 'prenom' => 'Thomas']);
    emailBrief($thomas, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString());

    Livewire::test(Brief::class)
        ->assertSee('mail(s) à relancer')
        ->assertSee('opportunité(s) qui stagnent')
        ->assertViewHas('digest', fn ($d) => $d['relances'] === 1 && array_key_exists('stagnantes', $d));
});

it('transmet à l’assistant un contexte enrichi (tâches en retard, sessions…)', function () {
    $capture = new stdClass;
    $capture->contexte = null;

    $this->app->bind(AssistantIA::class, fn () => new class($capture) implements AssistantIA
    {
        public function __construct(private stdClass $c) {}

        public function analyser(Contact $contact): \App\Services\IA\ResultatAnalyse
        {
            throw new RuntimeException('non utilisé');
        }

        public function redigerProspection(Contact $contact, ?string $angle = null, ?int $categorieId = null, bool $avecVocal = true): \App\Services\IA\ResultatProspection
        {
            throw new RuntimeException('non utilisé');
        }

        public function redigerReponse(Contact $contact): \App\Services\IA\ResultatProspection
        {
            throw new RuntimeException('non utilisé');
        }

        public function redigerMailRelance(Contact $contact): \App\Services\IA\ResultatProspection

        {

            throw new RuntimeException('non utilisé');

        }


        public function redigerVocalRelance(Contact $contact): string

        {

            return '';

        }


        public function redigerReponseTelegram(Contact $contact, string $echange): string
        {
            return '';
        }

        public function devinerProspect(string $adresse, ?string $corps): array
        {
            return [];
        }

        public function suggestions(array $contexte): array
        {
            $this->c->contexte = $contexte;

            return ['ok'];
        }
    });

    $c = Contact::factory()->create(['nom' => 'Durand']);
    App\Models\Activite::create([
        'titre' => 'Rappeler Durand', 'type' => 'tache',
        'contact_id' => $c->id, 'echeance' => now()->subDays(2),
    ]);
    App\Models\Seance::create(['titre' => 'Journée aura', 'date_debut' => now()->addWeeks(2), 'capacite' => 10]);

    Livewire::test(Brief::class)->call('genererSuggestions');

    $ctx = $capture->contexte;
    expect($ctx)->toHaveKeys([
        'taches_du_jour_ou_en_retard', 'opportunites_stagnantes',
        'sessions_a_venir_avec_places', 'leads_chauds_sans_suite', 'interesses_session_passee',
    ]);
    expect(collect($ctx['taches_du_jour_ou_en_retard'])->pluck('titre')->all())->toContain('Rappeler Durand');
    expect(collect($ctx['sessions_a_venir_avec_places'])->pluck('titre')->all())->toContain('Journée aura');
});

it('prépare le script d’un vocal de relance pour un contact à relancer qui a Instagram', function () {
    $this->app->bind(AssistantIA::class, fn () => new AssistantFactice());

    $thomas = Contact::factory()->create(['nom' => 'Lambert', 'prenom' => 'Thomas', 'instagram' => '@thomas.yoga', 'telephone' => null, 'linkedin' => null]);
    emailBrief($thomas, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString());

    $sansReseau = Contact::factory()->create(['nom' => 'Sans', 'prenom' => 'Réseau', 'instagram' => null, 'telephone' => null, 'linkedin' => null]);
    emailBrief($sansReseau, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString());

    Livewire::test(Brief::class)
        ->assertSeeHtml('preparerVocal('.$thomas->id.')')
        ->assertDontSeeHtml('preparerVocal('.$sansReseau->id.')')
        ->call('preparerVocal', $thomas->id)
        ->assertSet('vocalTexte', 'Bonjour Thomas, c’est Laurence. (script de vocal factice)')
        ->assertSee('Vocal de relance pour Thomas Lambert')
        ->assertSeeHtml('https://instagram.com/thomas.yoga')
        ->call('fermerRelance')
        ->assertSet('relanceContactId', null)
        ->assertDontSee('Vocal de relance pour');
});

it('prépare un mail de relance et le dépose dans la boîte d’où est parti le dernier mail', function () {
    $this->app->bind(AssistantIA::class, fn () => new AssistantFactice());
    $boite = App\Models\BoiteEmail::factory()->create(['email' => 'laurence@gmail.com', 'active' => true]);
    App\Models\BoiteEmail::factory()->create(['email' => 'autre@exemple.be', 'active' => true]);

    $depot = new class extends App\Services\Email\DeposeBrouillon
    {
        public array $appels = [];

        public function deposer(App\Models\BoiteEmail $boite, string $destinataire, string $objet, string $corps): string
        {
            $this->appels[] = compact('boite', 'destinataire', 'objet', 'corps');

            return 'Drafts';
        }
    };
    $this->app->instance(App\Services\Email\DeposeBrouillon::class, $depot);

    $thomas = Contact::factory()->create(['nom' => 'Lambert', 'prenom' => 'Thomas', 'email' => 'thomas@exemple.be']);
    emailBrief($thomas, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString());

    Livewire::test(Brief::class)
        ->assertSeeHtml('preparerMailRelance('.$thomas->id.')')
        ->call('preparerMailRelance', $thomas->id)
        ->assertSet('relanceMode', 'mail')
        ->assertSet('mailObjet', 'Re: Sujet')
        ->assertSee('Mail de relance pour Thomas Lambert')
        ->call('deposerMailRelance')
        ->assertSee('Brouillon déposé dans « Drafts » de laurence@gmail.com');

    expect($depot->appels)->toHaveCount(1);
    expect($depot->appels[0]['boite']->id)->toBe($boite->id);
    expect($depot->appels[0]['destinataire'])->toBe('thomas@exemple.be');
});

it('indique combien de fois un contact a déjà été relancé, et le retire après le maximum', function () {
    App\Models\Parametre::instance()->update(['relance_max' => 2]);

    $une = App\Models\Contact::factory()->create(['nom' => 'Une', 'prenom' => 'Anne']);
    emailBrief($une, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString());

    $deux = App\Models\Contact::factory()->create(['nom' => 'Deux', 'prenom' => 'Bea']);
    emailBrief($deux, Email::DIRECTION_SORTANT, Carbon::now()->subDays(20)->toDateString());
    emailBrief($deux, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString()); // 1re relance

    $trois = App\Models\Contact::factory()->create(['nom' => 'Trois', 'prenom' => 'Cléo']);
    emailBrief($trois, Email::DIRECTION_SORTANT, Carbon::now()->subDays(30)->toDateString());
    emailBrief($trois, Email::DIRECTION_SORTANT, Carbon::now()->subDays(20)->toDateString());
    emailBrief($trois, Email::DIRECTION_SORTANT, Carbon::now()->subDays(10)->toDateString()); // 2 relances = le maximum

    $calc = new App\Services\Relances\CalculRelances;
    expect($calc->aRelancer()->pluck('contact.id')->all())->toEqualCanonicalizing([$deux->id, $une->id]);
    expect($calc->sansReponse()->pluck('contact.id')->all())->toBe([$trois->id]);

    Livewire::test(Brief::class)
        ->assertSee('1re relance à faire')
        ->assertSee('Déjà relancé 1 fois · dernière relance')
        ->assertSee('Sans réponse après 2 relance(s)')
        ->assertSee('relancé 2 fois');
});
