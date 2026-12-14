<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefSalle extends Model
{
    protected $table = 'ref_salles';

    protected $fillable = [
        'lieu_id',
        'nom',
        'decoupable',
        'capacite_theatre',
        'capacite_classe',
        'capacite_cocktail',
        'capacite_banquet',
        'capacite_atelier',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'decoupable' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(RefLieu::class, 'lieu_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PrjSession::class, 'salle_id');
    }

    public function capacityForConfiguration(string $configuration): int
    {
        return match ($configuration) {
            'theatre' => (int) $this->capacite_theatre,
            'classe' => (int) $this->capacite_classe,
            'cocktail' => (int) $this->capacite_cocktail,
            'banquet' => (int) $this->capacite_banquet,
            'atelier' => (int) $this->capacite_atelier,
            default => 0,
        };
    }
}
