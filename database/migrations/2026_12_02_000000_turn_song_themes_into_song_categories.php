<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Les thèmes liturgiques (KAN-23) deviennent des catégories de chants, rangées par famille (KAN-95, décision de
// l'utilisateur du 1er décembre 2026) : temps liturgique (liste fixe), ordinaire de la liturgie et thème (administrables).
// Les lignes et leurs chants sont conservés : un thème nommé comme l'un des cinq temps le devient, les autres restent des
// thèmes, que l'admin reclasse ensuite.
return new class extends Migration
{
    // Les cinq temps liturgiques, sous le code de LiturgicalSeason (celui que le back calcule pour chaque messe : clé
    // stable pour les suggestions de chants du lot 6), avec leur nom et leur couleur liturgique
    private const array SEASONS = [
        'advent'    => ['Avent', '#6b3fa0',],
        'christmas' => ['Noël', '#c9a227',],
        'lent'      => ['Carême', '#6b3fa0',],
        'easter'    => ['Pâques', '#c9a227',],
        'ordinary'  => ['Temps ordinaire', '#2e7d4f',],
    ];

    // Liste de départ de l'ordinaire de la liturgie, tirée de la structure de messe de la CFF, dans l'ordre de la messe
    private const array ORDINARY = [
        'Entrée', 'Kyrie', 'Gloria', 'Psaume', 'Acclamation', 'Credo', 'Prière universelle', 'Quête', 'Offertoire',
        'Sanctus', 'Anamnèse', 'Pater noster', 'Paix', 'Agnus Dei', 'Communion', 'Action de grâce', 'Envoi',
    ];

    // Bleu CFF pour l'ordinaire de départ, que l'admin change ensuite
    private const string ORDINARY_COLOR = '#3a6fc9';

    public function up(): void
    {
        Schema::rename('song_themes', 'song_categories');
        Schema::rename('song_song_theme', 'song_song_category');

        Schema::table('song_song_category', function (Blueprint $table) {
            $table->renameColumn('song_theme_id', 'song_category_id');
        });

        // Le nom n'est plus unique que dans sa famille (index posé une fois les données rangées)
        Schema::table('song_categories', function (Blueprint $table) {
            $table->dropUnique('song_themes_name_unique');
            $table->string('family', 20)->default('theme');
            $table->string('code', 20)->nullable();
        });

        foreach (self::SEASONS as $code => [$name, $color]) {
            $this->claim($name, 'season', $code, $color);
        }

        foreach (self::ORDINARY as $name) {
            $this->claim($name, 'ordinary', null, null);
        }

        Schema::table('song_categories', function (Blueprint $table) {
            $table->unique(['family', 'name',]);
            $table->unique('code');
        });
    }

    // Retour aux thèmes, sans rien supprimer : chaque catégorie, de toute famille, redevient un thème avec ses chants (y
    // compris l'ordinaire créé ou reclassé par l'admin depuis, revue de la PR). Le nom redevient unique dans toute la
    // table : deux catégories de même nom dans deux familles (un thème « Noël » ajouté à côté du temps) ne peuvent pas
    // redevenir des thèmes. Comme les autres migrations, on s'arrête avant tout changement et on les liste, pour les
    // corriger à la main. Rejouée ensuite, la migration reprend les thèmes de même nom (voir `claim`)
    public function down(): void
    {
        $duplicates = DB::table('song_categories')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('name')
            ->pluck('name');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Catégories de même nom dans deux familles, à corriger avant le retour aux thèmes : '.$duplicates->implode(', ').'.',
            );
        }

        Schema::table('song_categories', function (Blueprint $table) {
            $table->dropUnique(['family', 'name',]);
            $table->dropUnique(['code',]);
        });

        Schema::table('song_categories', function (Blueprint $table) {
            $table->dropColumn(['family', 'code',]);
        });

        Schema::table('song_categories', function (Blueprint $table) {
            $table->unique('name', 'song_themes_name_unique');
        });

        Schema::table('song_song_category', function (Blueprint $table) {
            $table->renameColumn('song_category_id', 'song_theme_id');
        });

        Schema::rename('song_song_category', 'song_song_theme');
        Schema::rename('song_categories', 'song_themes');
    }

    // Une catégorie de départ (temps ou ordinaire) reprend le thème de même nom (sans tenir compte de la casse ni des
    // accents) : il passe dans sa famille avec son identifiant et ses chants, sous le nom canonique ; un temps prend en plus
    // son code et sa couleur liturgique, un moment de l'ordinaire garde la sienne. S'il y en a plusieurs (« Noël » et
    // « Noel »), leurs chants rejoignent le premier, sans doublon, et les autres disparaissent. Sans thème de ce nom, la
    // catégorie est créée (couleur liturgique pour un temps, Bleu CFF pour l'ordinaire). Rejouée, la migration ne recrée
    // donc rien
    private function claim(string $name, string $family, ?string $code, ?string $color): void
    {
        if (DB::table('song_categories')->where('family', $family)->where('name', $name)->exists()) {
            return;
        }

        $matches = $this->themesNamed($name);

        if ($matches->isEmpty()) {
            $this->insert($name, $color ?? self::ORDINARY_COLOR, $family, $code);

            return;
        }

        $keptId = $matches->first()->id;

        DB::table('song_categories')->where('id', $keptId)->update([
            'name'       => $name,
            'family'     => $family,
            'code'       => $code,
            ...($color === null ? [] : ['color' => $color,]),
            'updated_at' => now(),
        ]);

        foreach ($matches->slice(1) as $duplicate) {
            $songIds = DB::table('song_song_category')->where('song_category_id', $duplicate->id)->pluck('song_id');

            foreach ($songIds as $songId) {
                DB::table('song_song_category')->insertOrIgnore(['song_id' => $songId, 'song_category_id' => $keptId,]);
            }

            DB::table('song_song_category')->where('song_category_id', $duplicate->id)->delete();
            DB::table('song_categories')->where('id', $duplicate->id)->delete();
        }
    }

    /**
     * @return Collection<int, object{id: int, name: string}> les thèmes de ce nom, du plus ancien au plus récent
     */
    private function themesNamed(string $name): Collection
    {
        $key = $this->comparisonKey($name);

        return DB::table('song_categories')
            ->where('family', 'theme')
            ->orderBy('id')
            ->get(['id', 'name',])
            ->filter(fn (object $row) => $this->comparisonKey($row->name) === $key)
            ->values();
    }

    // Une catégorie n'est créée qu'une fois : rejouée, la migration ne la recrée pas
    private function insert(string $name, string $color, string $family, ?string $code): void
    {
        if (DB::table('song_categories')->where('family', $family)->where('name', $name)->exists()) {
            return;
        }

        DB::table('song_categories')->insert([
            'uuid'       => (string) Str::uuid(),
            'name'       => $name,
            'color'      => $color,
            'family'     => $family,
            'code'       => $code,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
};
