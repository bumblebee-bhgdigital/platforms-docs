<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versionen eines Dokuments: vollständiger Schnappschuss (Titel + alle Blöcke) als JSON.
 * kind: auto (Stand vor einer Änderung), manual (bewusst festgehalten, optional benannt), before_restore (Stand vor einer Wiederherstellung).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('docs_document_versions')) {
            return;
        }

        Schema::create('docs_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            // Dokument-Version (documents.version) zum Zeitpunkt des Schnappschusses
            $table->unsignedInteger('revision');
            $table->string('kind', 20)->default('auto');
            $table->string('label', 200)->nullable();
            $table->unsignedInteger('block_count')->default(0);
            $table->char('content_hash', 40);
            $table->longText('snapshot');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'id'], 'docs_document_versions_doc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docs_document_versions');
    }
};
