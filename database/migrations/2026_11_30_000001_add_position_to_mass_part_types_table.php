<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Parties d'une messe, dans l'ordre liturgique de la maquette 05-Messes-et-PPTX/web/03-Composition-messe : chaque messe
    // les reçoit vides à sa création (KAN-21), puis elles se composent (KAN-7)
    private const array PART_TYPES = ['Entrée', 'Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion', 'Envoi',];

    public function up(): void
    {
        Schema::table('mass_part_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->default(0);
        });

        // Les types de la maquette : créés s'ils manquent, rangés à leur place s'ils existent déjà
        foreach (self::PART_TYPES as $index => $name) {
            $attributes = ['position' => $index + 1, 'updated_at' => now(),];

            if (DB::table('mass_part_types')->where('name', $name)->exists()) {
                DB::table('mass_part_types')->where('name', $name)->update($attributes);

                continue;
            }

            DB::table('mass_part_types')->insert([...$attributes, 'name' => $name, 'created_at' => now(),]);
        }

        // Un type déjà en base hors de cette liste passe après l'Envoi, dans l'ordre de création
        $position = count(self::PART_TYPES);

        foreach (DB::table('mass_part_types')->whereNotIn('name', self::PART_TYPES)->orderBy('id')->pluck('id') as $id) {
            DB::table('mass_part_types')->where('id', $id)->update(['position' => ++$position,]);
        }
    }

    // Les types restent en base : des parties de messe peuvent y être rattachées
    public function down(): void
    {
        Schema::table('mass_part_types', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
