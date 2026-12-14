<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogReservation extends Model
{
    protected $table = 'log_reservations';

    protected $fillable = [
        'evenement_id',
        'prestation_id',
        'quantite',
        'quantite_sortie',
        'quantite_retournee',
        'date_debut',
        'date_fin',
        'statut',
    ];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'quantite_sortie' => 'integer',
            'quantite_retournee' => 'integer',
            'date_debut' => 'date:Y-m-d',
            'date_fin' => 'date:Y-m-d',
        ];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(PrjEvenement::class, 'evenement_id');
    }

    public function prestation(): BelongsTo
    {
        return $this->belongsTo(RefPrestation::class, 'prestation_id');
    }
}
