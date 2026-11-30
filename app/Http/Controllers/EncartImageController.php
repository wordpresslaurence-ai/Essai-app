<?php

namespace App\Http\Controllers;

use App\Models\Encart;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Image d'un encart, servie uniquement à la personne connectée (stockage privé). */
class EncartImageController extends Controller
{
    public function __invoke(Encart $encart): StreamedResponse
    {
        abort_unless(filled($encart->image) && Storage::disk('local')->exists($encart->image), 404);

        $nom = \Illuminate\Support\Str::slug($encart->nom).'.'.pathinfo($encart->image, PATHINFO_EXTENSION);

        return Storage::disk('local')->response($encart->image, $nom, ['Cache-Control' => 'private, max-age=86400']);
    }
}
