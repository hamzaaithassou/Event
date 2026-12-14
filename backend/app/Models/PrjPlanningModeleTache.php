<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrjPlanningModeleTache extends Model
{
    protected $table = 'prj_planning_modele_taches';

    protected $fillable = ['modele_id', 'titre', 'description', 'decalage_jours', 'duree_jours', 'priorite', 'ordre'];

    protected function casts(): array
    {
        return [
            'decalage_jours' => 'integer',
            'duree_jours' => 'integer',
            'ordre' => 'integer',
        ];
    }

    public function modele(): BelongsTo
    {
        return $this->belongsTo(PrjPlanningModele::class, 'modele_id');
    }
}
