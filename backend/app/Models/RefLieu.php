<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefLieu extends Model
{
    protected $table = 'ref_lieux';

    protected $fillable = ['code', 'nom', 'adresse', 'ville', 'capacite', 'contact', 'telephone', 'email', 'actif'];

    protected function casts(): array
    {
        return [
            'capacite' => 'integer',
            'actif' => 'boolean',
        ];
    }

    public function salles(): HasMany
    {
        return $this->hasMany(RefSalle::class, 'lieu_id');
    }
}
