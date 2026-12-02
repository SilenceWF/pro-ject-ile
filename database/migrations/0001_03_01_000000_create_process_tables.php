<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A request process (e.g. new product development): its form, stages, departments and default tasks.
        Schema::create('processes', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->json('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->timestamps();
        });

        // Every change to a process is a new version; requests keep the version they started with.
        Schema::create('process_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->string('hash', 64);
            $table->string('source', 20)->default('pack'); // pack | admin
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['process_id', 'version']);
        });

        Schema::create('process_coordinators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['process_id', 'user_id']);
        });

        Schema::create('process_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last')->default(0);
            $table->unique(['process_id', 'year']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('process_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_status', 20)->nullable()->index(); // new | active | info | rejected | done
            $table->string('stage_key', 40)->nullable();
            $table->string('decision', 40)->nullable();
            $table->text('decision_note')->nullable();
            $table->text('info_request')->nullable();
            $table->json('request_data')->nullable();
        });

        // When each stage started and ended: the dates on the design record.
        Schema::create('project_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('stage_key', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('entered_at');
            $table->timestamp('left_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_stages');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('process_version_id');
            $table->dropConstrainedForeignId('requester_id');
            $table->dropColumn(['request_status', 'stage_key', 'decision', 'decision_note', 'info_request', 'request_data']);
        });
        foreach (['process_counters', 'process_coordinators', 'process_versions', 'processes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
