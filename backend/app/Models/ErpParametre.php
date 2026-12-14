<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErpParametre extends Model
{
    protected $table = 'erp_parametres';

    protected $fillable = ['cle', 'valeur', 'description'];

    public static function getValue(string $cle, mixed $default = null): mixed
    {
        return static::query()->where('cle', $cle)->value('valeur') ?? $default;
    }
}
