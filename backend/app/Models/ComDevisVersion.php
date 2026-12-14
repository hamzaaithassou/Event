<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComDevisVersion extends Model
{
    protected $table = 'com_devis_versions';

    protected $fillable = [
        'devis_id',
        'numero_version',
        'auteur_id',
        'motif',
        'statut_version',
        'remise_globale_valeur',
        'remise_globale_type',
        'total_ht',
        'total_tva',
        'total_ttc',
        'cout_estime',
        'marge',
        'taux_marge',
    ];

    protected function casts(): array
    {
        return [
            'remise_globale_valeur' => 'decimal:2',
            'total_ht' => 'decimal:2',
            'total_tva' => 'decimal:2',
            'total_ttc' => 'decimal:2',
            'cout_estime' => 'decimal:2',
            'marge' => 'decimal:2',
            'taux_marge' => 'decimal:2',
        ];
    }

    public function devis(): BelongsTo
    {
        return $this->belongsTo(ComDevis::class, 'devis_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(ComDevisLigne::class, 'version_id');
    }

    public function remises(): HasMany
    {
        return $this->hasMany(ComRemise::class, 'version_id')->orderByDesc('created_at');
    }
}
