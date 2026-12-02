<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Structure des messes (KAN-107, décisions du cadrage du lot 6, 2 décembre 2026). Les sept types de partie figés de KAN-21
// (`mass_part_types`) deviennent la structure de la chorale : ses éléments ordonnés, chacun avec un libellé, un type (chant,
// lecture, prière, annonce, antienne, autre), la catégorie de l'ordinaire d'un chant (KAN-95), « Dimanche seulement », et ce
// qu'il accepte en plus de son contenu (un chant facultatif pour un élément non chanté, un texte pour un chant). Chaque messe
// garde sa copie de ses éléments (`mass_parts` : position, libellé, type, catégorie, texte), qu'on change sans toucher à la
// structure ni aux autres messes ; supprimer un élément de la structure laisse les messes intactes. Les parties existantes
// deviennent des éléments chantés, dans leur ordre. `prayer_id` et `antiphon`, jamais saisis, sont retirés
return new class extends Migration
{
    // Structure de la CFF (21 éléments, décision du 1er décembre 2026 ; « Évangile » plutôt que « 3e lecture ») : libellé,
    // type, catégorie de l'ordinaire (par son nom, famille `ordinary`), dimanche seulement, chant facultatif (élément non
    // chanté), texte possible (chant)
    private const array STRUCTURE = [
        ['Chant d\'entrée', 'chant', 'Entrée', false, false, false,],
        ['Kyrie', 'chant', 'Kyrie', false, false, false,],
        ['Gloria', 'chant', 'Gloria', true, false, false,],
        ['1re lecture', 'lecture', null, false, false, false,],
        ['Psaume', 'lecture', 'Psaume', false, true, false,],
        ['2e lecture', 'lecture', null, true, false, false,],
        ['Acclamation', 'chant', 'Acclamation', false, false, false,],
        ['Évangile', 'lecture', null, false, false, false,],
        ['Credo', 'chant', 'Credo', true, false, true,],
        ['Prière universelle', 'priere', 'Prière universelle', false, true, false,],
        ['Quête', 'chant', 'Quête', false, false, false,],
        ['Offertoire', 'chant', 'Offertoire', false, false, false,],
        ['Sanctus', 'chant', 'Sanctus', false, false, false,],
        ['Anamnèse', 'chant', 'Anamnèse', false, false, false,],
        ['Pater noster', 'chant', 'Pater noster', false, false, true,],
        ['Paix', 'chant', 'Paix', false, false, false,],
        ['Agnus Dei', 'chant', 'Agnus Dei', false, false, false,],
        ['Communion (chant 1)', 'chant', 'Communion', false, false, false,],
        ['Communion (chant 2)', 'chant', 'Communion', false, false, false,],
        ['Action de grâce', 'chant', 'Action de grâce', false, false, false,],
        ['Envoi', 'chant', 'Envoi', false, false, false,],
    ];

    // Parties de KAN-21 renommées en éléments de la structure (« Communion » devient « Communion (chant 1) »)
    private const array RENAMED = ['Entrée' => 'Chant d\'entrée', 'Communion' => 'Communion (chant 1)',];

    // Les sept parties de KAN-21, dans leur ordre, pour le retour arrière
    private const array ORIGINAL = ['Entrée', 'Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion', 'Envoi',];

    public function up(): void
    {
        $this->ensureNothingIsLost();

        Schema::table('mass_part_types', function (Blueprint $table) {
            $table->string('kind', 20)->default('chant');
            $table->foreignId('song_category_id')->nullable()->constrained('song_categories')->nullOnDelete();
            $table->boolean('sunday_only')->default(false);
            $table->boolean('allows_song')->default(true);
            $table->boolean('allows_text')->default(false);
        });

        foreach (self::RENAMED as $old => $new) {
            DB::table('mass_part_types')->where('name', $old)->update(['name' => $new, 'updated_at' => now(),]);
        }

        $this->writeStructure();

        Schema::table('mass_parts', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('label', 100)->nullable();
            $table->string('kind', 20)->default('chant');
            $table->foreignId('song_category_id')->nullable()->constrained('song_categories')->nullOnDelete();
            $table->boolean('allows_song')->default(true);
            $table->boolean('allows_text')->default(false);
            $table->text('text')->nullable();
        });

        $this->copyStructureIntoParts();

        Schema::table('mass_parts', function (Blueprint $table) {
            $table->string('label', 100)->nullable(false)->change();
            // L'élément de la structure dont la partie vient : supprimé de la structure, il laisse la messe intacte
            $table->dropForeign(['mass_part_type_id',]);
        });

        Schema::table('mass_parts', function (Blueprint $table) {
            $table->foreignId('mass_part_type_id')->nullable()->change();
            $table->foreign('mass_part_type_id')->references('id')->on('mass_part_types')->nullOnDelete();
            $table->dropConstrainedForeignId('prayer_id');
            $table->dropColumn('antiphon');
            $table->index(['mass_id', 'position',]);
        });
    }

    public function down(): void
    {
        $this->ensureOnlyOriginalParts();

        Schema::table('mass_parts', function (Blueprint $table) {
            $table->dropIndex(['mass_id', 'position',]);
            $table->foreignId('prayer_id')->nullable()->constrained('prayers')->nullOnDelete();
            $table->text('antiphon')->nullable();
            $table->dropForeign(['mass_part_type_id',]);
        });

        Schema::table('mass_parts', function (Blueprint $table) {
            $table->foreignId('mass_part_type_id')->nullable(false)->change();
            $table->foreign('mass_part_type_id')->references('id')->on('mass_part_types')->cascadeOnDelete();
            $table->dropConstrainedForeignId('song_category_id');
            $table->dropColumn(['position', 'label', 'kind', 'allows_song', 'allows_text', 'text',]);
        });

        $renamed = array_flip(self::RENAMED);
        $originalNames = array_map(fn (string $name) => self::RENAMED[$name] ?? $name, self::ORIGINAL);

        // Les éléments ajoutés par la structure ne sont plus rattachés à aucune partie (contrôlé plus haut)
        DB::table('mass_part_types')->whereNotIn('name', $originalNames)->delete();

        foreach ($renamed as $new => $old) {
            DB::table('mass_part_types')->where('name', $new)->update(['name' => $old, 'updated_at' => now(),]);
        }

        foreach (self::ORIGINAL as $index => $name) {
            DB::table('mass_part_types')->where('name', $name)->update(['position' => $index + 1,]);
        }

        Schema::table('mass_part_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('song_category_id');
            $table->dropColumn(['kind', 'sunday_only', 'allows_song', 'allows_text',]);
        });
    }

    // Rien n'est perdu sans le dire : `prayer_id` et `antiphon` n'ont jamais été saisis (aucune route), et un élément de la
    // structure ne peut pas déjà porter le nouveau nom d'une partie (le nom est unique). Sinon, la migration s'arrête et le dit
    private function ensureNothingIsLost(): void
    {
        $filled = DB::table('mass_parts')->whereNotNull('prayer_id')->orWhereNotNull('antiphon')->count();

        if ($filled > 0) {
            throw new RuntimeException(
                "{$filled} partie(s) de messe ont une prière ou une antienne, que la structure des messes retire : à reprendre à la main avant de migrer.",
            );
        }

        foreach (self::RENAMED as $old => $new) {
            if (DB::table('mass_part_types')->where('name', $old)->exists() && DB::table('mass_part_types')->where('name', $new)->exists()) {
                throw new RuntimeException("« {$old} » et « {$new} » existent tous deux : à fusionner à la main avant de migrer.");
            }
        }
    }

    // Les 21 éléments, à leur place : repris par leur nom s'ils existent, créés sinon. Un type de partie hors de cette liste
    // reste un chant, après l'Envoi, dans son ordre
    private function writeStructure(): void
    {
        $categories = DB::table('song_categories')->where('family', 'ordinary')->pluck('id', 'name');

        foreach (self::STRUCTURE as $index => [$name, $kind, $category, $sundayOnly, $withSong, $withText]) {
            $attributes = [
                'position'         => $index + 1,
                'kind'             => $kind,
                'song_category_id' => $category === null ? null : ($categories[$category] ?? null),
                'sunday_only'      => $sundayOnly,
                'allows_song'      => $kind === 'chant' || $withSong,
                'allows_text'      => $kind !== 'chant' || $withText,
                'updated_at'       => now(),
            ];

            if (DB::table('mass_part_types')->where('name', $name)->exists()) {
                DB::table('mass_part_types')->where('name', $name)->update($attributes);

                continue;
            }

            DB::table('mass_part_types')->insert([...$attributes, 'name' => $name, 'created_at' => now(),]);
        }

        $position = count(self::STRUCTURE);
        $names = array_column(self::STRUCTURE, 0);

        foreach (DB::table('mass_part_types')->whereNotIn('name', $names)->orderBy('position')->orderBy('id')->pluck('id') as $id) {
            DB::table('mass_part_types')->where('id', $id)->update(['position' => ++$position,]);
        }
    }

    // Chaque partie existante reçoit la copie de son élément (libellé, type, catégorie, ce qu'il accepte), et sa place dans sa
    // messe : l'ordre de ses parties, par identifiant, comme jusqu'ici
    private function copyStructureIntoParts(): void
    {
        $elements = DB::table('mass_part_types')->get()->keyBy('id');
        $positions = [];

        DB::table('mass_parts')->orderBy('mass_id')->orderBy('id')->get(['id', 'mass_id', 'mass_part_type_id',])
            ->each(function (object $part) use ($elements, &$positions) {
                $element = $elements[$part->mass_part_type_id];
                $positions[$part->mass_id] = ($positions[$part->mass_id] ?? 0) + 1;

                DB::table('mass_parts')->where('id', $part->id)->update([
                    'position'         => $positions[$part->mass_id],
                    'label'            => $element->name,
                    'kind'             => $element->kind,
                    'song_category_id' => $element->song_category_id,
                    'allows_song'      => $element->allows_song,
                    'allows_text'      => $element->allows_text,
                ]);
            });
    }

    // Retour arrière : les messes ne doivent plus avoir que des parties chantées venues des sept parties de KAN-21, sans texte.
    // Sinon il s'arrête, sans rien changer : ces éléments n'ont pas d'équivalent avant la structure
    private function ensureOnlyOriginalParts(): void
    {
        $originalNames = array_map(fn (string $name) => self::RENAMED[$name] ?? $name, self::ORIGINAL);
        $originalIds = DB::table('mass_part_types')->whereIn('name', $originalNames)->pluck('id');
        $count = DB::table('mass_parts')
            ->where(fn ($query) => $query
                ->whereNull('mass_part_type_id')
                ->orWhereNotIn('mass_part_type_id', $originalIds)
                ->orWhere('kind', '!=', 'chant')
                ->orWhereNotNull('text'))
            ->count();

        if ($count > 0) {
            throw new RuntimeException(
                "{$count} élément(s) de messe n'existaient pas avant la structure des messes : à retirer avant de revenir en arrière.",
            );
        }
    }
};
