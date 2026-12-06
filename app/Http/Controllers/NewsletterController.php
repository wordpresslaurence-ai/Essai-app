<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Contracts\View\View;

/**
 * Inscription à la newsletter depuis le lien personnel d'un mail (page publique).
 * L'ouverture du lien ne change rien (les messageries ouvrent parfois les liens
 * pour les vérifier) : seul le bouton « Je m'inscris » inscrit la personne.
 */
class NewsletterController extends Controller
{
    public function afficher(string $jeton): View
    {
        return view('newsletter-inscription', ['contact' => $this->contact($jeton), 'jeton' => $jeton, 'fait' => false]);
    }

    public function confirmer(string $jeton): View
    {
        $contact = $this->contact($jeton);
        $contact->inscrireNewsletter('lien d’inscription d’un mail');

        return view('newsletter-inscription', ['contact' => $contact, 'jeton' => $jeton, 'fait' => true]);
    }

    private function contact(string $jeton): Contact
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{20,40}$/', $jeton) === 1, 404);

        return Contact::where('desinscription_jeton', $jeton)->firstOrFail();
    }
}
