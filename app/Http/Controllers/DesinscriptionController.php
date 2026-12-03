<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Contracts\View\View;

/**
 * Page publique de désinscription (lien au bas des mails). L'ouverture du lien ne
 * change rien : certaines messageries ouvrent les liens toutes seules pour les
 * vérifier. Seul le bouton « Confirmer » désinscrit la personne.
 */
class DesinscriptionController extends Controller
{
    public function afficher(string $jeton): View
    {
        return view('desinscription', ['contact' => $this->contact($jeton), 'jeton' => $jeton, 'fait' => false]);
    }

    public function confirmer(string $jeton): View
    {
        $contact = $this->contact($jeton);
        $contact->desinscrire();

        return view('desinscription', ['contact' => $contact, 'jeton' => $jeton, 'fait' => true]);
    }

    private function contact(string $jeton): Contact
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{20,40}$/', $jeton) === 1, 404);

        return Contact::where('desinscription_jeton', $jeton)->firstOrFail();
    }
}
