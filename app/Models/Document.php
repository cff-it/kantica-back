<?php

namespace App\Models;

use App\Enums\DocumentKind;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Document du menu « Documentation ». Désigné par son UUID dans les adresses ; brouillon sans `published_at`.
 *
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string|null $description
 * @property DocumentKind $kind
 * @property int $document_category_id
 * @property int|null $event_id
 * @property array<string, mixed>|null $content
 * @property string|null $file_path
 * @property string|null $file_name
 * @property int|null $file_size
 * @property int $version
 * @property Carbon|null $published_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DocumentCategory $category
 * @property-read Event|null $event
 */
class Document extends Model
{
    use HasUuids;

    protected $fillable = [
        'title', 'description', 'kind', 'document_category_id', 'event_id', 'content', 'file_path', 'file_name', 'file_size',
        'version', 'published_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'kind'         => DocumentKind::class,
            'content'      => 'array',
            'file_size'    => 'integer',
            'version'      => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid',];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
