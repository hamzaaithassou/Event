<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefClient extends Model
{
    protected $table = 'ref_clients';

    protected $fillable = ['code', 'nom', 'type', 'contact', 'email', 'telephone', 'adresse', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function devis(): HasMany
    {
        return $this->hasMany(ComDevis::class, 'client_id');
    }

    public function evenements(): HasMany
    {
        return $this->hasMany(PrjEvenement::class, 'client_id');
    }
}
