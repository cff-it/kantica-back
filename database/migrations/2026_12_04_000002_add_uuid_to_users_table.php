<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// KAN-113 (lot 7) : un compte est désigné par un UUID dans les adresses (`/members/{uuid}`, `/users/{uuid}`), comme une messe
// depuis KAN-105. Chaque compte existant en reçoit un ; `id` reste la clé interne et celle des clés étrangères
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
        });

        DB::table('users')
            ->whereNull('uuid')
            ->orderBy('id')
            ->pluck('id')
            ->each(fn (int $id) => DB::table('users')->where('id', $id)->update(['uuid' => (string) Str::uuid(),]));

        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->change();
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
