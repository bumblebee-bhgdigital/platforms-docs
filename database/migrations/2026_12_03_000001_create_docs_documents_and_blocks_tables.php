<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('docs_documents')) {
            Schema::create('docs_documents', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
                $table->string('title');
                // draft | done | archived
                $table->string('status', 20)->default('draft');
                // Hochgezählt bei jeder Änderung (Basis für Versionsprüfung)
                $table->unsignedInteger('version')->default(1);
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['team_id', 'status']);
            });
        }

        if (! Schema::hasTable('docs_blocks')) {
            Schema::create('docs_blocks', function (Blueprint $table) {
                $table->id();
                // Stabile Block-ID (ULID): bleibt bei Umsortieren/Bearbeiten gleich
                $table->char('block_id', 26)->unique();
                $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
                // heading | paragraph | list | code | quote | divider
                $table->string('type', 20)->default('paragraph');
                $table->longText('content')->nullable();
                $table->unsignedInteger('position');
                $table->timestamps();

                $table->index(['document_id', 'position']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('docs_blocks');
        Schema::dropIfExists('docs_documents');
    }
};
