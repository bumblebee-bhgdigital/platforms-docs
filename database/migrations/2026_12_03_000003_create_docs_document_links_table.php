<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lose Kopplung eines Dokuments an beliebige Objekte (Morph-Alias + ID), z. B. Projekt, Gremium, Sitzung, Organisations-Knoten.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('docs_document_links')) {
            return;
        }

        Schema::create('docs_document_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            $table->string('linkable_type', 100);
            $table->unsignedBigInteger('linkable_id');
            // z. B. protocol | concept | template
            $table->string('role', 50)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['document_id', 'linkable_type', 'linkable_id'], 'docs_document_links_unique');
            $table->index(['linkable_type', 'linkable_id'], 'docs_document_links_linkable_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docs_document_links');
    }
};
