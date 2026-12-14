<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrjPlanningModele extends Model
{
    protected $table = 'prj_planning_modeles';

    protected $fillable = ['nom', 'type_evenement', 'description', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function taches(): HasMany
    {
        return $this->hasMany(PrjPlanningModeleTache::class, 'modele_id')->orderBy('decalage_jours');
    }
}
