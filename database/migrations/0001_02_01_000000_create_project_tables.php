<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            // Short code used for task numbers (WEB → WEB-12) or, for process projects, the request number.
            $table->string('key', 40)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('color', 7)->default('#F08A24');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visibility', 20)->default('members'); // members | public
            $table->string('status', 20)->default('active')->index(); // planned | active | on_hold | done | cancelled
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('next_action')->nullable();
            $table->date('next_action_due')->nullable();
            $table->unsignedInteger('task_seq')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        // A member is a person or a whole department.
        Schema::create('project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('member_type', 20); // user | department
            $table->unsignedBigInteger('member_id');
            $table->string('role', 20)->default('editor'); // lead | editor | viewer
            $table->timestamps();
            $table->unique(['project_id', 'member_type', 'member_id']);
            $table->index(['member_type', 'member_id']);
        });

        Schema::create('task_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40)->nullable(); // set for the default statuses, which are translated
            $table->string('name')->nullable();
            $table->string('category', 20); // todo | doing | blocked | done
            $table->string('color', 7)->default('#94A3B8');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('tasks')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('status_id')->constrained('task_statuses')->restrictOnDelete();
            $table->string('priority', 10)->default('normal'); // low | normal | high | urgent
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable()->index();
            $table->decimal('estimate_hours', 7, 2)->nullable();
            $table->double('position')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Tasks created by a process template carry its key, so re-applying never duplicates them.
            $table->string('source_key')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
            $table->unique(['project_id', 'source_key']);
        });

        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('tasks')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['task_id', 'depends_on_id']);
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->boolean('is_done')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('commentable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        // Human-readable history shown in the app ("who changed what and when").
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['activities', 'attachments', 'comments', 'checklist_items', 'task_dependencies', 'tasks', 'task_statuses', 'project_members', 'projects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
