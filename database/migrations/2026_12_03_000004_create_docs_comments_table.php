<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kommentar-Threads am Dokument oder an einem Block (optional mit zitierter Textstelle).
 * Wurzelkommentar: parent_id = null (trägt block_id/anchor_text und den Erledigt-Status), Antworten: parent_id = Wurzel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('docs_comments')) {
            return;
        }

        Schema::create('docs_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            // Block-Anker (stabile ULID); null = Kommentar am ganzen Dokument. Bleibt stehen, wenn der Block später gelöscht wird.
            $table->char('block_id', 26)->nullable();
            // Zitierte Textstelle im Block
            $table->string('anchor_text', 500)->nullable();
            $table->text('body');
            // Dokument-Version, in der die Antwort eine Änderung umgesetzt hat (Verweis auf die Änderung)
            $table->unsignedInteger('doc_version')->nullable();
            // z. B. {"changed_block_ids": [...]}
            $table->text('refs')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by_user_id')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['document_id', 'parent_id'], 'docs_comments_thread_idx');
            $table->index(['document_id', 'block_id'], 'docs_comments_block_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docs_comments');
    }
};
