<?php

namespace App\Http\Controllers;

use App\Services\Newsletter\ImagesNewsletter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Images de la newsletter, publiques : les messageries des abonnés doivent pouvoir les afficher. */
class NewsletterImageController extends Controller
{
    public function __invoke(string $fichier): StreamedResponse
    {
        $chemin = ImagesNewsletter::DOSSIER.'/'.$fichier;
        abort_unless(preg_match('/^[A-Za-z0-9]{24}\.(png|jpg|gif)$/', $fichier) === 1 && Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->response($chemin, null, ['Cache-Control' => 'public, max-age=31536000']);
    }
}
