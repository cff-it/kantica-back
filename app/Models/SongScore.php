<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Partition d'un chant (KAN-100) : un fichier PDF, JPEG ou PNG sur le disque des partitions (`kantica.scores.disk`). Une
 * partition masquée n'est montrée qu'à l'admin.
 *
 * @property int $id
 * @property string $uuid
 * @property int $song_id
 * @property string $original_name
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property bool $is_masked
 * @property int|null $uploaded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SongScore extends Model
{
    use HasUuids;

    protected $fillable = ['song_id', 'original_name', 'path', 'mime', 'size', 'is_masked', 'uploaded_by',];

    protected $casts = ['is_masked' => 'boolean', 'size' => 'integer',];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }
}
