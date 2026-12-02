<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Lectures du jour (KAN-109) : un élément de la structure, et sa copie dans chaque messe, peut recevoir une lecture de l'AELF
// (`reading` : `lecture_1`, `psaume`, `lecture_2`, `acclamation`, `evangile`) ; l'élément d'une messe en garde la référence
// (`reference`) et le titre (`title`, le refrain pour le psaume), son texte allant dans `text`. Les éléments de départ sont
// reconnus par leur libellé (sans casse ni accents) ; les parties des messes existantes reçoivent la lecture de leur élément.
// L'acclamation porte désormais un texte (le verset de l'Évangile)
return new class extends Migration
{
    private const array READINGS = [
        '1re lecture' => 'lecture_1',
        'psaume'      => 'psaume',
        '2e lecture'  => 'lecture_2',
        'acclamation' => 'acclamation',
        'evangile'    => 'evangile',
    ];

    public function up(): void
    {
        Schema::table('mass_part_types', function (Blueprint $table) {
            $table->string('reading', 20)->nullable()->after('allows_text');
        });

        Schema::table('mass_parts', function (Blueprint $table) {
            $table->string('reading', 20)->nullable()->after('allows_text');
            $table->string('reference', 255)->nullable()->after('reading');
            $table->text('title')->nullable()->after('reference');
        });

        $assigned = [];

        foreach (DB::table('mass_part_types')->orderBy('position')->orderBy('id')->get(['id', 'name',]) as $element) {
            $reading = self::READINGS[Str::ascii(Str::lower(trim($element->name)))] ?? null;

            // Une lecture par élément de la structure : le premier libellé reconnu la garde
            if ($reading === null || in_array($reading, $assigned, true)) {
                continue;
            }

            $assigned[] = $reading;
            $changes = ['reading' => $reading,];

            if ($reading === 'acclamation') {
                $changes['allows_text'] = true;
            }

            DB::table('mass_part_types')->where('id', $element->id)->update($changes);
            DB::table('mass_parts')->where('mass_part_type_id', $element->id)->update($changes);
        }
    }

    public function down(): void
    {
        Schema::table('mass_parts', function (Blueprint $table) {
            $table->dropColumn(['reading', 'reference', 'title',]);
        });

        Schema::table('mass_part_types', function (Blueprint $table) {
            $table->dropColumn('reading');
        });
    }
};
