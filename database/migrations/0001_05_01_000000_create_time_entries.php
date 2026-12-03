<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Time worked on tasks. A row with started_at and no minutes is a running timer.
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('task_code', 40); // kept when the task is deleted
            $table->date('work_date');
            $table->unsignedInteger('minutes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->string('source', 10)->default('manual'); // timer | manual | sheet
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'work_date']);
            $table->index(['project_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
    }
};
