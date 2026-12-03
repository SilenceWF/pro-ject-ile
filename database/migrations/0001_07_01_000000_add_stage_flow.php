<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stages can now run in parallel, be skipped, gated and routed by a decision.
        Schema::table('project_stages', function (Blueprint $table) {
            $table->boolean('skipped')->default(false);
            $table->string('outcome', 12)->nullable(); // completed | skipped | override | jump | closed
            $table->string('decision', 40)->nullable(); // the decision recorded while the stage was open
            $table->string('note', 500)->nullable();    // reason for an override or a jump
        });
    }

    public function down(): void
    {
        Schema::table('project_stages', function (Blueprint $table) {
            $table->dropColumn(['skipped', 'outcome', 'decision', 'note']);
        });
    }
};
