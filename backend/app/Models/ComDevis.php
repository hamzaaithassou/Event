<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComDevis extends Model
{
    protected $table = 'com_devis';

    protected $fillable = [
        'numero',
        'intitule',
        'type_evenement',
        'client_id',
        'lieu_id',
        'commercial_id',
        'date_creation',
        'date_validite',
        'date_debut_souhaitee',
        'date_fin_souhaitee',
        'statut',
        'version_courante_id',
        'taux_tva',
        'total_ht',
        'total_tva',
        'total_ttc',
        'cout_estime',
        'marge',
        'taux_marge',
        'conditions_paiement',
        'evenement_id',
        'date_envoi',
    ];

    protected function casts(): array
    {
        return [
            'date_creation' => 'date:Y-m-d',
            'date_validite' => 'date:Y-m-d',
            'date_debut_souhaitee' => 'date:Y-m-d',
            'date_fin_souhaitee' => 'date:Y-m-d',
            'date_envoi' => 'datetime',
            'taux_tva' => 'decimal:2',
            'total_ht' => 'decimal:2',
            'total_tva' => 'decimal:2',
            'total_ttc' => 'decimal:2',
            'cout_estime' => 'decimal:2',
            'marge' => 'decimal:2',
            'taux_marge' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(RefClient::class, 'client_id');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(RefLieu::class, 'lieu_id');
    }

    public function commercial(): BelongsTo
    {
        return $this->belongsTo(User::class, 'commercial_id');
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(PrjEvenement::class, 'evenement_id');
    }

    public function versionCourante(): BelongsTo
    {
        return $this->belongsTo(ComDevisVersion::class, 'version_courante_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ComDevisVersion::class, 'devis_id')->orderByDesc('numero_version');
    }

    public function historiqueStatuts(): HasMany
    {
        return $this->hasMany(ComHistoriqueStatut::class, 'devis_id')->orderByDesc('created_at');
    }
}
