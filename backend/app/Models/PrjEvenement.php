<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PrjEvenement extends Model
{
    protected $table = 'prj_evenements';

    protected $fillable = [
        'reference',
        'nom',
        'type_evenement',
        'client_id',
        'lieu_id',
        'responsable_id',
        'date_montage',
        'date_debut',
        'date_fin',
        'date_demontage',
        'budget_prevu',
        'cout_reel',
        'statut',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date_montage' => 'date:Y-m-d',
            'date_debut' => 'date:Y-m-d',
            'date_fin' => 'date:Y-m-d',
            'date_demontage' => 'date:Y-m-d',
            'budget_prevu' => 'decimal:2',
            'cout_reel' => 'decimal:2',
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

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function devisSource(): HasOne
    {
        return $this->hasOne(ComDevis::class, 'evenement_id');
    }

    public function taches(): HasMany
    {
        return $this->hasMany(PrjTache::class, 'evenement_id')->orderBy('date_debut');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PrjSession::class, 'evenement_id')->orderBy('date_session')->orderBy('heure_debut');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(LogReservation::class, 'evenement_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(LogIncident::class, 'evenement_id');
    }

    public function demandesAchat(): HasMany
    {
        return $this->hasMany(AchDemande::class, 'evenement_id');
    }

    public function commandesAchat(): HasMany
    {
        return $this->hasMany(AchCommande::class, 'evenement_id');
    }
}
