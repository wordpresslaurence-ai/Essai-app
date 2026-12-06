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

    public const EN_ENVOI = 'en_envoi';

    public const ENVOYEE = 'envoyee';

    public const STATUTS = [
        self::BROUILLON => 'Brouillon',
        self::EN_ENVOI => 'En cours d’envoi',
        self::ENVOYEE => 'Envoyée',
    ];

    public const TYPES_BLOCS = [
        'titre' => 'Titre',
        'texte' => 'Texte',
        'image' => 'Image',
        'bouton' => 'Bouton',
        'separateur' => 'Séparateur',
    ];

    protected $fillable = ['objet', 'apercu', 'blocs', 'statut', 'test_envoye_le'];

    /** Valeurs par défaut, connues dès la création (comme en base). */
    protected $attributes = ['statut' => self::BROUILLON];

    protected function casts(): array
    {
        return ['blocs' => 'array', 'test_envoye_le' => 'datetime'];
    }

    public function envois(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(NewsletterEnvoi::class);
    }

    public function estBrouillon(): bool
    {
        return $this->statut === self::BROUILLON;
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? (string) $this->statut;
    }

    /** @return list<array<string, string>> */
    public function blocsPropres(): array
    {
        return array_values(array_filter($this->blocs ?? [], fn ($b) => is_array($b) && isset(self::TYPES_BLOCS[$b['type'] ?? ''])));
    }
}
