<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AchCommande extends Model
{
    protected $table = 'ach_commandes';

    protected $fillable = [
        'numero',
        'demande_id',
        'evenement_id',
        'fournisseur_id',
        'createur_id',
        'objet',
        'quantite',
        'prix_unitaire',
        'montant_total',
        'hors_budget',
        'statut',
        'validateur_id',
        'date_validation',
        'commentaire_validation',
        'impute_cout_reel',
    ];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_unitaire' => 'decimal:2',
            'montant_total' => 'decimal:2',
            'hors_budget' => 'boolean',
            'date_validation' => 'datetime',
            'impute_cout_reel' => 'boolean',
        ];
    }

    public function demande(): BelongsTo
    {
        return $this->belongsTo(AchDemande::class, 'demande_id');
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(PrjEvenement::class, 'evenement_id');
    }

    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(RefFournisseur::class, 'fournisseur_id');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'createur_id');
    }

    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validateur_id');
    }
}
