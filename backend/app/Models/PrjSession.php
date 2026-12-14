<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrjSession extends Model
{
    protected $table = 'prj_sessions';

    protected $fillable = [
        'evenement_id',
        'salle_id',
        'nom',
        'date_session',
        'heure_debut',
        'heure_fin',
        'type_session',
        'nb_participants_prevu',
        'configuration',
        'capacite_max',
    ];

    protected function casts(): array
    {
        return [
            'date_session' => 'date:Y-m-d',
            'nb_participants_prevu' => 'integer',
            'capacite_max' => 'integer',
        ];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(PrjEvenement::class, 'evenement_id');
    }

    public function salle(): BelongsTo
    {
        return $this->belongsTo(RefSalle::class, 'salle_id');
    }
}
