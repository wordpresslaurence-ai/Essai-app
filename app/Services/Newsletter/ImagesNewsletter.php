<?php

namespace App\Services\Newsletter;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Images de la newsletter : enregistrées à part, réduites à 1 200 px de large au
 * plus (un mail lourd s'affiche mal et plaît moins aux filtres), puis servies
 * publiquement (les messageries des abonnés doivent pouvoir les afficher).
 */
class ImagesNewsletter
{
    public const DOSSIER = 'newsletter';

    public const LARGEUR_MAX = 1200;

    /** Retourne le chemin enregistré (newsletter/xxxx.png). */
    public static function enregistrer(UploadedFile $fichier): string
    {
        $extension = strtolower($fichier->getClientOriginalExtension() ?: $fichier->extension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $chemin = self::DOSSIER.'/'.Str::random(24).'.'.$extension;

        $contenu = (string) file_get_contents($fichier->getRealPath());
        Storage::disk('local')->put($chemin, self::reduire($contenu, $extension) ?? $contenu);

        return $chemin;
    }

    /** Réduit l'image si GD est disponible ; sinon null (l'original est gardé). */
    private static function reduire(string $contenu, string $extension): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! in_array($extension, ['jpg', 'png'], true)) {
            return null;
        }
        $image = @imagecreatefromstring($contenu);
        if ($image === false || imagesx($image) <= self::LARGEUR_MAX) {
            return null;
        }

        $reduite = imagescale($image, self::LARGEUR_MAX);
        if ($reduite === false) {
            return null;
        }
        imagealphablending($reduite, false);
        imagesavealpha($reduite, true);

        ob_start();
        $extension === 'png' ? imagepng($reduite, null, 8) : imagejpeg($reduite, null, 85);

        return (string) ob_get_clean();
    }
}
