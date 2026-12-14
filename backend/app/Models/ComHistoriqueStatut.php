<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComHistoriqueStatut extends Model
{
    protected $table = 'com_historique_statuts';

    protected $fillable = ['devis_id', 'ancien_statut', 'nouveau_statut', 'auteur_id', 'commentaire'];

    public function devis(): BelongsTo
    {
        return $this->belongsTo(ComDevis::class, 'devis_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
