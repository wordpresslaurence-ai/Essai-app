<?php

use App\Livewire\Actions\Logout;
use App\Livewire\Activites\Formulaire as ActiviteFormulaire;
use App\Livewire\Activites\Liste as ActivitesListe;
use App\Livewire\Contacts\ExportNewsletter;
use App\Livewire\Contacts\FicheDetail;
use App\Livewire\Contacts\Formulaire;
use App\Livewire\Contacts\GestionEtiquettes;
use App\Livewire\Contacts\ImportCsv;
use App\Livewire\Contacts\Liste;
use App\Livewire\Pipeline\Formulaire as PipelineFormulaire;
use App\Livewire\Pipeline\Tableau as PipelineTableau;
use App\Livewire\TableauBord;
use Illuminate\Support\Facades\Route;

Route::redirect('/', 'dashboard');

Route::get('dashboard', TableauBord::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Module Contacts (protégé par l'authentification)
// Réception des réservations du site (module 013) : appel de serveur à serveur,
// sans connexion, protégé par le jeton secret de l'adresse.
Route::post('webhooks/reservations/{jeton}', \App\Http\Controllers\WebhookReservationController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.reservations');

// Réception des messages envoyés au robot Telegram (module 018) : Telegram joint
// le secret convenu dans un en-tête.
Route::post('webhooks/telegram', \App\Http\Controllers\WebhookTelegramController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.telegram');

// Désinscription (lien au bas des mails de prospection et de relance) : page publique.
Route::get('desinscription/{jeton}', [\App\Http\Controllers\DesinscriptionController::class, 'afficher'])
    ->middleware('throttle:30,1')->name('desinscription');
Route::post('desinscription/{jeton}', [\App\Http\Controllers\DesinscriptionController::class, 'confirmer'])
    ->middleware('throttle:10,1')->name('desinscription.confirmer');

// Newsletter : inscription en un clic depuis le lien d'un mail (page publique),
// et inscriptions envoyées par le formulaire du site (Kadence, adresse secrète).
Route::get('newsletter/inscription/{jeton}', [\App\Http\Controllers\NewsletterController::class, 'afficher'])
    ->middleware('throttle:30,1')->name('newsletter.inscription');
Route::post('newsletter/inscription/{jeton}', [\App\Http\Controllers\NewsletterController::class, 'confirmer'])
    ->middleware('throttle:10,1')->name('newsletter.inscription.confirmer');
Route::get('newsletter/images/{fichier}', \App\Http\Controllers\NewsletterImageController::class)
    ->name('newsletter.image');
Route::get('newsletter/desinscription/{jeton}', [\App\Http\Controllers\NewsletterController::class, 'afficherDesinscription'])
    ->middleware('throttle:30,1')->name('newsletter.desinscription');
Route::post('newsletter/desinscription/{jeton}', [\App\Http\Controllers\NewsletterController::class, 'desinscrire'])
    ->middleware('throttle:10,1')->name('newsletter.desinscription.confirmer');
Route::post('webhooks/newsletter/{jeton}', \App\Http\Controllers\WebhookNewsletterController::class)
    ->middleware('throttle:30,1')->name('webhooks.newsletter');

Route::middleware(['auth'])->group(function () {
    Route::get('contacts', Liste::class)->name('contacts.index');
    Route::get('contacts/creer', Formulaire::class)->name('contacts.creer');
    Route::get('contacts/import', ImportCsv::class)->name('contacts.import');
    Route::get('contacts/newsletter', ExportNewsletter::class)->name('contacts.newsletter');
    Route::get('contacts/{contact}', FicheDetail::class)->name('contacts.fiche');
    Route::get('contacts/{contact}/modifier', Formulaire::class)->name('contacts.modifier');
    Route::get('contacts/{contact}/debrief', \App\Livewire\Contacts\DebriefAppel::class)->name('contacts.debrief');
    Route::get('etiquettes', GestionEtiquettes::class)->name('etiquettes.index');

    // Module Organisation : Pôles & Catégories (module 006)
    Route::get('organisation', \App\Livewire\Organisation\Gestion::class)->name('organisation.index');

    // Module Sessions & listes d'attente (module 008)
    Route::get('sessions', \App\Livewire\Sessions\Liste::class)->name('sessions.index');
    Route::get('sessions/parcours', \App\Livewire\Sessions\Parcours::class)->name('sessions.parcours');
    Route::get('sessions/creer', \App\Livewire\Sessions\Formulaire::class)->name('sessions.creer');
    Route::get('sessions/{seance}', \App\Livewire\Sessions\Fiche::class)->name('sessions.fiche');
    Route::get('sessions/{seance}/modifier', \App\Livewire\Sessions\Formulaire::class)->name('sessions.modifier');
    // Campagne d'invitations à une session (module 012)
    Route::get('sessions/{seance}/contenu', \App\Livewire\Sessions\Contenus::class)->name('sessions.contenu');
    Route::get('sessions/{seance}/acces', \App\Livewire\Sessions\Acces::class)->name('sessions.acces');
    Route::get('sessions/{seance}/dates', \App\Livewire\Sessions\Dates::class)->name('sessions.dates');
    Route::get('sessions/{seance}/paiements', \App\Livewire\Sessions\Paiements::class)->name('sessions.paiements');
    Route::get('sessions/{seance}/avis', \App\Livewire\Sessions\Avis::class)->name('sessions.avis');
    Route::get('sessions/{seance}/suivi', \App\Livewire\Sessions\Suivi::class)->name('sessions.suivi');
    Route::get('sessions/{seance}/message', \App\Livewire\Sessions\MessageInscrits::class)->name('sessions.message');
    Route::get('sessions/{seance}/invitations', \App\Livewire\Sessions\Invitations::class)->name('sessions.invitations');

    // Assistant (module 005)
    Route::get('assistant', \App\Livewire\Assistant\Brief::class)->name('assistant.brief');
    Route::get('mails', \App\Livewire\Assistant\MailsRecents::class)->name('mails.index');

    // Réglages de l'assistant (module 005)
    Route::get('reglages', \App\Livewire\Reglages\Assistant::class)->name('reglages.assistant');

    // Réglages : boîtes e-mail multiples (module 009)
    Route::get('reglages/boites', \App\Livewire\Reglages\BoitesEmail::class)->name('reglages.boites');

    // Réglages : réservations reçues du site (module 013)
    Route::get('reglages/reservations', \App\Livewire\Reglages\ReservationsSite::class)->name('reglages.reservations');

    // Réglages : modèles de messages (module 012)
    Route::get('reglages/telegram', \App\Livewire\Reglages\Telegram::class)->name('reglages.telegram');
    Route::get('reglages/newsletter', \App\Livewire\Reglages\Newsletter::class)->name('reglages.newsletter');
    Route::get('newsletters', \App\Livewire\Newsletters\Liste::class)->name('newsletters.index');
    Route::get('newsletters/{newsletter}', \App\Livewire\Newsletters\Editeur::class)->name('newsletters.editer');
    Route::get('newsletters/{newsletter}/envoi', \App\Livewire\Newsletters\Envoi::class)->name('newsletters.envoi');
    Route::get('reglages/modeles', \App\Livewire\Reglages\ModelesMessage::class)->name('reglages.modeles');

    // Sauvegarde : téléchargement des données métier (sans secrets)
    Route::get('sauvegarde', [\App\Http\Controllers\SauvegardeController::class, 'telecharger'])->name('sauvegarde');

    // Module Prospection (Option B : brief pour ChatGPT, tri et import côté CRM)
    Route::get('prospection', \App\Livewire\Prospection\Liste::class)->name('prospection.index');
    Route::get('prospection/radar', \App\Livewire\Prospection\Radar::class)->name('prospection.radar');
    Route::get('prospection/encarts', \App\Livewire\Prospection\Encarts::class)->name('prospection.encarts');
    Route::get('prospection/lots/{lot}', \App\Livewire\Prospection\Lot::class)->name('prospection.lot');
    Route::get('encarts/{encart}/image', \App\Http\Controllers\EncartImageController::class)->name('encarts.image');
    Route::get('prospection/creer', \App\Livewire\Prospection\Formulaire::class)->name('prospection.creer');
    Route::get('prospection/{recherche}/modifier', \App\Livewire\Prospection\Formulaire::class)->name('prospection.modifier');
    Route::get('prospection/{recherche}/resultats', \App\Livewire\Prospection\Resultats::class)->name('prospection.resultats');

    // Module Pipeline
    Route::get('pipeline', PipelineTableau::class)->name('pipeline.index');
    Route::get('pipeline/creer', PipelineFormulaire::class)->name('pipeline.creer');
    Route::get('pipeline/{opportunite}/modifier', PipelineFormulaire::class)->name('pipeline.modifier');

    // Module Activités
    Route::get('activites', ActivitesListe::class)->name('activites.index');
    Route::get('activites/creer', ActiviteFormulaire::class)->name('activites.creer');
    Route::get('activites/{activite}/modifier', ActiviteFormulaire::class)->name('activites.modifier');

    Route::post('logout', function (Logout $logout) {
        $logout();

        return redirect('/');
    })->name('logout');
});

require __DIR__.'/auth.php';
