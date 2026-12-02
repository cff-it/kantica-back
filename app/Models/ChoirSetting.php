<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglage de la chorale (KAN-106) : une ligne par réglage, désigné par sa clé (`mass_time`…), sa valeur en JSON. Les clés
 * connues et leurs valeurs par défaut sont dans ChoirSettings.
 *
 * @property string $key
 * @property mixed $value
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ChoirSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value',];

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
