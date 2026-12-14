<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefPrestation extends Model
{
    protected $table = 'ref_prestations';

    protected $fillable = [
        'reference',
        'categorie',
        'designation',
        'description',
        'unite',
        'type',
        'quantite_parc',
        'etat_materiel',
        'prix_vente',
        'cout_estime',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'quantite_parc' => 'integer',
            'prix_vente' => 'decimal:2',
            'cout_estime' => 'decimal:2',
            'actif' => 'boolean',
        ];
    }

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(RefPackage::class, 'ref_package_prestations', 'prestation_id', 'package_id')
            ->withPivot('quantite')
            ->withTimestamps();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(LogReservation::class, 'prestation_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(LogIncident::class, 'prestation_id');
    }
}
