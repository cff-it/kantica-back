<?php

namespace App\Models;

use App\Observers\SongSearchObserver;
use App\Support\SongCategoryOrder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string|null $author
 * @property string|null $reference
 * @property string|null $notes
 * @property list<string>|null $aliases noms usuels (KAN-98), liste vide par défaut
 * @property int|null $mass_setting_id messe chantée (KAN-99), une au plus
 * @property string $search_title titre normalisé (KAN-101, SongSearchText), aussi la clé de tri du répertoire
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
// Texte de recherche (KAN-101) : SongSearchObserver le recalcule à chaque enregistrement du chant
#[ObservedBy([SongSearchObserver::class,])]
class Song extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['title', 'author', 'reference', 'notes', 'aliases', 'mass_setting_id',];

    // Un chant créé sans noms usuels en a une liste vide, comme ceux d'avant la colonne (migration de KAN-98)
    protected $attributes = ['aliases' => '[]',];

    protected $casts = ['aliases' => 'array',];

    // Texte de recherche (KAN-101) : jamais renvoyé, chaque ressource choisit ses champs, mais à l'abri d'un toArray()
    protected $hidden = ['search_title', 'search_aliases', 'search_details', 'search_related', 'search_lyrics',];

    // L'UUID est dans la colonne `uuid` ; `id` reste l'entier auto-incrémenté (par défaut, HasUuids cible la clé primaire)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    // Catégories (KAN-95, anciens thèmes liturgiques de KAN-23), dans l'ordre de l'écran « Catégories » : temps
    // liturgiques, ordinaire de la liturgie, thèmes
    public function categories(): BelongsToMany
    {
        return SongCategoryOrder::apply($this->belongsToMany(SongCategory::class, 'song_song_category'));
    }

    // Livrets où le chant a une page (KAN-96), dans l'ordre de leur création, celui de l'écran « Livrets » : sans livret
    // choisi, le répertoire montre la page du premier
    // Messe chantée du chant (KAN-99) : une au plus (décision du cadrage)
    public function massSetting(): BelongsTo
    {
        return $this->belongsTo(MassSetting::class);
    }

    public function libretti(): BelongsToMany
    {
        return $this->belongsToMany(Libretto::class, 'song_libretti')
            ->withPivot('page')
            ->orderBy('libretti.id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SongSection::class)->orderBy('position');
    }

    // Partitions (KAN-100), dans l'ordre de dépôt
    public function scores(): HasMany
    {
        return $this->hasMany(SongScore::class)->orderBy('id');
    }

    // Liens (KAN-100 : YouTube ou autre, type déduit de l'adresse), dans l'ordre de saisie
    public function links(): HasMany
    {
        return $this->hasMany(SongLink::class);
    }

    public function massSongs(): HasMany
    {
        return $this->hasMany(MassSong::class);
    }
}
