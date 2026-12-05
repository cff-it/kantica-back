<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Événements (KAN-117, lot 8) :
// - `uuid` : un événement est désigné par un UUID dans les adresses (comme une messe, KAN-105) ;
// - `event_type_id` remplace le texte `type` : chaque événement garde son type (« autre » devient « Événement
//   particulier ») ;
// - `place_id` remplace le texte libre `location` : chaque lieu saisi devient une entrée de la liste des lieux (même nom,
//   espaces retirés autour, 100 caractères au plus ; un lieu saisi sous plusieurs formes, casse ou accents, n'en fait
//   qu'un) ;
// - `manager_id` : le responsable, un membre, facultatif ;
// - `cancelled_at` : l'annulation, posée à la main et réversible (les autres statuts se calculent sur les dates).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
            $table->foreignId('event_type_id')->nullable()->after('name')->constrained('event_types');
            $table->foreignId('place_id')->nullable()->after('date_end')->constrained('places');
            $table->foreignId('manager_id')->nullable()->after('place_id')->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable()->after('attendances_recorded_at');
        });

        $typeIds = DB::table('event_types')->whereNotNull('code')->pluck('id', 'code');
        $now = now();
        // Un lieu saisi sous plusieurs formes (« Salle paroissiale », « salle paroissiale ») n'en fait qu'un, sous la première
        // forme rencontrée : les noms des lieux se comparent sans casse ni accents (KAN-117). Un lieu déjà dans la liste (la
        // migration rejouée après son retour arrière) est repris
        $key = fn (string $name) => Str::ascii(Str::lower($name));
        $placeIds = [];

        foreach (DB::table('places')->orderBy('id')->get(['id', 'name',]) as $place) {
            $placeIds[$key($place->name)] ??= $place->id;
        }

        DB::table('events')->orderBy('id')->get(['id', 'type', 'location',])->each(function (object $event) use ($typeIds, $now, $key, &$placeIds) {
            $placeId = null;
            // Le nom d'un lieu tient en 100 caractères : un lieu saisi plus long est coupé
            $name = trim(mb_substr(trim((string) $event->location), 0, 100));

            if ($name !== '') {
                $placeId = $placeIds[$key($name)]
                    ??= DB::table('places')->insertGetId(['name' => $name, 'created_at' => $now, 'updated_at' => $now,]);
            }

            DB::table('events')->where('id', $event->id)->update([
                'uuid'          => (string) Str::uuid(),
                'event_type_id' => $typeIds[$event->type] ?? $typeIds['autre'],
                'place_id'      => $placeId,
            ]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['type', 'date_start',]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['type', 'location',]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->change();
            $table->unique('uuid');
            $table->foreignId('event_type_id')->nullable(false)->change();
            $table->index(['event_type_id', 'date_start',]);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('type', 20)->default('autre')->after('name');
            $table->string('location', 255)->nullable()->after('date_end');
        });

        $codes = DB::table('event_types')->pluck('code', 'id');
        $places = DB::table('places')->pluck('name', 'id');
        // Seules valeurs de l'ancien enum `EventType` (cast de `type` du code d'avant) : une Récollection ou un type ajouté
        // par la chorale redeviennent « autre », sinon toute lecture de l'événement finirait en erreur 500
        $oldTypes = ['repetition', 'messe', 'concert', 'autre',];

        DB::table('events')->orderBy('id')->get(['id', 'event_type_id', 'place_id',])->each(function (object $event) use ($codes, $places, $oldTypes) {
            $code = $codes[$event->event_type_id] ?? null;

            DB::table('events')->where('id', $event->id)->update([
                'type'     => in_array($code, $oldTypes, true) ? $code : 'autre',
                'location' => $event->place_id === null ? null : ($places[$event->place_id] ?? null),
            ]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['event_type_id', 'date_start',]);
            $table->dropUnique(['uuid']);
            $table->dropConstrainedForeignId('event_type_id');
            $table->dropConstrainedForeignId('place_id');
            $table->dropConstrainedForeignId('manager_id');
            $table->dropColumn(['uuid', 'cancelled_at',]);
            $table->index(['type', 'date_start',]);
        });
    }
};
