<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents du menu « Documentation » : rédigés dans Kantica (`content`, JSON de l'éditeur) ou importés (`file_*`, un PDF sur
 * le disque des documents). Sans `published_at`, un document est un brouillon. `version` augmente à chaque enregistrement :
 * un enregistrement parti d'une version dépassée est refusé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->string('kind', 20);
            // Index posés à la main : PostgreSQL n'en crée pas pour une clé étrangère
            $table->foreignId('document_category_id')->index()->constrained('document_categories')->restrictOnDelete();
            // Un événement supprimé laisse son document, sans événement
            $table->foreignId('event_id')->nullable()->index()->constrained('events')->nullOnDelete();
            $table->json('content')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
