<?php

use App\Livewire\Newsletters\Editeur;
use App\Livewire\Newsletters\Envoi;
use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\Newsletter;
use App\Models\NewsletterEnvoi;
use App\Models\Parametre;
use App\Models\Seance;
use App\Models\User;
use App\Services\Newsletter\EnvoiNewsletter;
use App\Services\Newsletter\EnvoiSmtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->boite = BoiteEmail::factory()->create(['email' => 'laurence@homeharmony.be', 'active' => true]);
    Parametre::instance()->update(['newsletter_boite_id' => $this->boite->id, 'newsletter_expediteur' => 'Laurence · Home Harmony', 'newsletter_limite_jour' => 70]);
    $this->smtp = new class extends EnvoiSmtp
    {
        public array $envois = [];

        public bool $echoue = false;

        public function envoyer(BoiteEmail $boite, string $nomExpediteur, string $destinataire, string $objet, string $html, string $texte, array $entetes = []): void
        {
            if ($this->echoue) {
                throw new RuntimeException('Envoi impossible pour l’instant : serveur injoignable');
            }
            $this->envois[] = compact('destinataire', 'objet', 'html', 'texte', 'entetes');
        }
    };
    app()->instance(EnvoiSmtp::class, $this->smtp);
});

function abonne(string $prenom, string $email): Contact
{
    $c = Contact::factory()->create(['prenom' => $prenom, 'email' => $email]);
    $c->inscrireNewsletter('formulaire du site');

    return $c->fresh();
}

it('choisit les destinataires : abonnés et participants, sans désinscrits ni doublons', function () {
    $marie = abonne('Marie', 'marie@exemple.be');
    abonne('Copie', 'MARIE@exemple.be'); // même adresse : un seul mail
    $partie = abonne('Partie', 'partie@exemple.be');
    $partie->desinscrireNewsletter();
    $stop = abonne('Stop', 'stop@exemple.be');
    $stop->update(['ne_plus_contacter' => true]);
    $invalide = abonne('Invalide', 'invalide@exemple.be');
    $invalide->forceFill(['email_invalide_le' => now()])->save();

    $seance = Seance::create(['titre' => 'Journée aura', 'capacite' => 10]);
    $paul = Contact::factory()->create(['prenom' => 'Paul', 'email' => 'paul@exemple.be']);
    $seance->inscrire($paul);

    $service = app(EnvoiNewsletter::class);
    expect($service->destinataires(true, false)->pluck('id')->all())->toBe([$marie->id]);
    expect($service->destinataires(true, true)->pluck('id')->all())->toBe([$marie->id, $paul->id]);
    expect($service->destinataires(false, false))->toBeEmpty();
});

it('envoie à chacun sa newsletter, avec son lien de désinscription et la désinscription en un clic', function () {
    $marie = abonne('Marie', 'marie@exemple.be');
    $paul = abonne('Paul', 'paul@exemple.be');
    $n = Newsletter::create(['objet' => 'Décembre', 'blocs' => [['type' => 'titre', 'texte' => 'Bonjour {prenom},']]]);

    $page = Livewire::test(Envoi::class, ['newsletter' => $n])
        ->assertSee('Abonnés à la newsletter (2)')
        ->call('preparer');
    expect($n->fresh()->statut)->toBe(Newsletter::EN_ENVOI);
    expect($n->envois()->count())->toBe(2);
    expect($this->smtp->envois)->toBe([]); // rien ne part à la préparation

    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeFalse();
    expect($n->fresh()->statut)->toBe(Newsletter::ENVOYEE);

    expect($this->smtp->envois)->toHaveCount(2);
    $premier = $this->smtp->envois[0];
    $lien = route('newsletter.desinscription', $marie->fresh()->desinscription_jeton);
    expect($premier['destinataire'])->toBe('marie@exemple.be');
    expect($premier['html'])->toContain('Bonjour Marie,')->toContain($lien);
    expect($premier['entetes'])->toBe(['List-Unsubscribe' => '<'.$lien.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    expect($this->smtp->envois[1]['html'])->toContain('Bonjour Paul,');

    // Elle ne peut plus être modifiée.
    Livewire::test(Editeur::class, ['newsletter' => $n->fresh()])->set('objet', 'Autre')->call('enregistrer');
    expect($n->fresh()->objet)->toBe('Décembre');
});

it('respecte la limite par 24 heures, et reprend le lendemain', function () {
    Parametre::instance()->update(['newsletter_limite_jour' => 2]);
    foreach (['a', 'b', 'c'] as $l) {
        abonne(strtoupper($l), $l.'@exemple.be');
    }
    $n = Newsletter::create(['objet' => 'Décembre', 'blocs' => []]);
    $page = Livewire::test(Envoi::class, ['newsletter' => $n])->call('preparer');

    Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0));
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeFalse();
    expect($page->get('etat'))->toBe('quota');
    expect($this->smtp->envois)->toHaveCount(2);
    $page->call('$refresh')->assertSee('Limite du jour atteinte')->assertSee('08/12 à 11:01');

    Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 2));
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeFalse();
    expect($this->smtp->envois)->toHaveCount(3);
    expect($n->fresh()->statut)->toBe(Newsletter::ENVOYEE);
    Carbon::setTestNow();
});

it('écarte une personne désinscrite entre-temps, et s’arrête après trois erreurs à la suite', function () {
    $marie = abonne('Marie', 'marie@exemple.be');
    foreach (['a', 'b', 'c', 'd'] as $l) {
        abonne(strtoupper($l), $l.'@exemple.be');
    }
    $n = Newsletter::create(['objet' => 'Décembre', 'blocs' => []]);
    $page = Livewire::test(Envoi::class, ['newsletter' => $n])->call('preparer');
    $marie->desinscrireNewsletter();

    expect($page->instance()->suivant())->toBeTrue();
    expect(NewsletterEnvoi::where('contact_id', $marie->id)->value('statut'))->toBe(NewsletterEnvoi::ECARTE);

    $this->smtp->echoue = true;
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeTrue();
    expect($page->instance()->suivant())->toBeFalse();
    expect($page->get('etat'))->toBe('arret');
    $page->call('$refresh')->assertSee('serveur injoignable');

    $this->smtp->echoue = false;
    $page->call('reessayer');
    while ($page->instance()->suivant()) {
    }
    expect($n->envois()->where('statut', NewsletterEnvoi::ENVOYE)->count())->toBe(4);
});
