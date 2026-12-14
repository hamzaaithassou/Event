<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComDevisLigne extends Model
{
    protected $table = 'com_devis_lignes';

    protected $fillable = [
        'version_id',
        'prestation_id',
        'package_id',
        'libelle_snapshot',
        'type_snapshot',
        'unite_snapshot',
        'quantite',
        'prix_vente_unitaire',
        'cout_unitaire_estime',
        'cout_manquant',
        'remise_montant',
        'total_ligne',
    ];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_vente_unitaire' => 'decimal:2',
            'cout_unitaire_estime' => 'decimal:2',
            'cout_manquant' => 'boolean',
            'remise_montant' => 'decimal:2',
            'total_ligne' => 'decimal:2',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ComDevisVersion::class, 'version_id');
    }

    public function prestation(): BelongsTo
    {
        return $this->belongsTo(RefPrestation::class, 'prestation_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(RefPackage::class, 'package_id');
    }
}
