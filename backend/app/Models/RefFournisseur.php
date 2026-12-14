<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefFournisseur extends Model
{
    protected $table = 'ref_fournisseurs';

    protected $fillable = ['code', 'nom', 'categorie_service', 'contact', 'email', 'telephone', 'conditions_paiement', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function demandes(): HasMany
    {
        return $this->hasMany(AchDemande::class, 'fournisseur_id');
    }

    public function commandes(): HasMany
    {
        return $this->hasMany(AchCommande::class, 'fournisseur_id');
    }
}
