<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un numéro de la newsletter : objet, phrase d'aperçu (affichée après l'objet
 * dans la boîte de réception) et blocs (titre, texte, image, bouton, séparateur).
 */
class Newsletter extends Model
{
    public const BROUILLON = 'brouillon';

    public const TYPES_BLOCS = [
        'titre' => 'Titre',
        'texte' => 'Texte',
        'image' => 'Image',
        'bouton' => 'Bouton',
        'separateur' => 'Séparateur',
    ];

    protected $fillable = ['objet', 'apercu', 'blocs', 'statut', 'test_envoye_le'];

    protected function casts(): array
    {
        return ['blocs' => 'array', 'test_envoye_le' => 'datetime'];
    }

    /** @return list<array<string, string>> */
    public function blocsPropres(): array
    {
        return array_values(array_filter($this->blocs ?? [], fn ($b) => is_array($b) && isset(self::TYPES_BLOCS[$b['type'] ?? ''])));
    }
}
