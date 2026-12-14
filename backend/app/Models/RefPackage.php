<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RefPackage extends Model
{
    protected $table = 'ref_packages';

    protected $fillable = ['code', 'nom', 'description', 'prix_package', 'actif'];

    protected function casts(): array
    {
        return [
            'prix_package' => 'decimal:2',
            'actif' => 'boolean',
        ];
    }

    public function prestations(): BelongsToMany
    {
        return $this->belongsToMany(RefPrestation::class, 'ref_package_prestations', 'package_id', 'prestation_id')
            ->withPivot('quantite')
            ->withTimestamps();
    }
}
