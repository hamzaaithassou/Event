<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComRemise extends Model
{
    protected $table = 'com_remises';

    protected $fillable = [
        'version_id',
        'type_remise',
        'valeur',
        'montant_calcule',
        'statut_validation',
        'demandeur_id',
        'validateur_id',
        'date_decision',
        'commentaire',
    ];

    protected function casts(): array
    {
        return [
            'valeur' => 'decimal:2',
            'montant_calcule' => 'decimal:2',
            'date_decision' => 'datetime',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ComDevisVersion::class, 'version_id');
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validateur_id');
    }
}
