<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Uid\Ulid;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('docs_tabs')) {
            Schema::create('docs_tabs', function (Blueprint $table) {
                $table->id();
                // Stabile Tab-ID (ULID)
                $table->char('tab_id', 26)->unique();
                $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
                $table->string('title');
                $table->unsignedInteger('position');
                $table->timestamps();

                $table->index(['document_id', 'position']);
            });
        }

        if (! Schema::hasColumn('docs_blocks', 'tab_id')) {
            Schema::table('docs_blocks', function (Blueprint $table) {
                $table->char('tab_id', 26)->nullable()->after('document_id');
                $table->index(['document_id', 'tab_id']);
            });
        }

        // Bestehende Dokumente bekommen einen Tab, dem alle ihre Blöcke gehören
        foreach (DB::table('docs_documents')->pluck('id') as $documentId) {
            if (DB::table('docs_tabs')->where('document_id', $documentId)->exists()) {
                continue;
            }
            $tabId = (string) new Ulid();
            DB::table('docs_tabs')->insert(['tab_id' => $tabId, 'document_id' => $documentId, 'title' => 'Tab 1', 'position' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('docs_blocks')->where('document_id', $documentId)->whereNull('tab_id')->update(['tab_id' => $tabId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('docs_blocks', 'tab_id')) {
            Schema::table('docs_blocks', function (Blueprint $table) {
                $table->dropIndex(['document_id', 'tab_id']);
                $table->dropColumn('tab_id');
            });
        }
        Schema::dropIfExists('docs_tabs');
    }
};
