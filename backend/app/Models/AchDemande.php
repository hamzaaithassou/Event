<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AchDemande extends Model
{
    protected $table = 'ach_demandes';

    protected $fillable = [
        'reference',
        'evenement_id',
        'fournisseur_id',
        'demandeur_id',
        'besoin',
        'quantite',
        'cout_estime',
        'statut',
        'commentaire',
    ];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'cout_estime' => 'decimal:2',
        ];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(PrjEvenement::class, 'evenement_id');
    }

    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(RefFournisseur::class, 'fournisseur_id');
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }
}
