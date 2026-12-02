<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Statut du programme d'une messe (KAN-110) : « draft » (brouillon) ou « ready » (prêt) ; « Terminé » se calcule d'après la
// date (MassStatus::effective). Il remplace « partagé ou non » (`is_public`, KAN-11), qui n'est plus lu. Messes existantes
// (décision du cadrage) : passées, prêtes (donc terminées) ; à venir et partagées, prêtes ; les autres, brouillons. Une
// messe prête sans lien de partage en reçoit un, pour que « Partager » ait une adresse à copier
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->string('status', 10)->default('draft')->after('prayer_cycle');
        });

        $today = Carbon::now(config('kantica.timezone'))->toDateString();

        DB::table('masses')->where('date', '<', $today)->update(['status' => 'ready',]);
        DB::table('masses')
            ->where('date', '>=', $today)
            ->where('is_public', true)
            ->whereNotNull('share_token')
            ->update(['status' => 'ready',]);

        DB::table('masses')
            ->where('status', 'ready')
            ->whereNull('share_token')
            ->orderBy('id')
            ->pluck('id')
            ->each(fn (int $id) => DB::table('masses')->where('id', $id)->update(['share_token' => Str::random(32),]));
    }

    public function down(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
