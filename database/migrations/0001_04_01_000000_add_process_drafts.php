<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The process builder works on a draft; publishing it creates a new version.
        Schema::table('processes', function (Blueprint $table) {
            $table->json('draft')->nullable();
            $table->unsignedInteger('draft_rev')->default(0);
            $table->foreignId('draft_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('draft_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('processes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('draft_by');
            $table->dropColumn(['draft', 'draft_rev', 'draft_updated_at']);
        });
    }
};
