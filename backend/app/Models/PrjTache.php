<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrjTache extends Model
{
    protected $table = 'prj_taches';

    protected $fillable = [
        'evenement_id',
        'responsable_id',
        'depend_de_tache_id',
        'titre',
        'description',
        'date_debut',
        'date_echeance',
        'duree_jours',
        'priorite',
        'statut',
        'generee_par_modele',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date:Y-m-d',
            'date_echeance' => 'date:Y-m-d',
            'duree_jours' => 'integer',
            'generee_par_modele' => 'boolean',
        ];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(PrjEvenement::class, 'evenement_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function prerequis(): BelongsTo
    {
        return $this->belongsTo(PrjTache::class, 'depend_de_tache_id');
    }

    public function dependances(): HasMany
    {
        return $this->hasMany(PrjTache::class, 'depend_de_tache_id');
    }
}
