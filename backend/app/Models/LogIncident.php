<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogIncident extends Model
{
    protected $table = 'log_incidents';

    protected $fillable = ['evenement_id', 'prestation_id', 'type', 'quantite', 'cout', 'description', 'statut'];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'cout' => 'decimal:2',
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
