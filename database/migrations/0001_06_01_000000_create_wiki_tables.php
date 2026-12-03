<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A space: the wiki of a project, or a company space (e.g. "Quality procedures").
        Schema::create('wiki_spaces', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->json('name');
            $table->text('description')->nullable();
            $table->string('color', 7)->default('#64748B');
            $table->foreignId('project_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('visibility', 10)->default('company'); // company | members
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('wiki_space_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('wiki_spaces')->cascadeOnDelete();
            $table->string('member_type', 12); // user | department
            $table->unsignedBigInteger('member_id');
            $table->string('role', 10)->default('editor'); // editor | reader
            $table->timestamps();
            $table->unique(['space_id', 'member_type', 'member_id']);
        });

        Schema::create('wiki_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('wiki_spaces')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('wiki_pages')->nullOnDelete();
            $table->string('title');
            $table->string('slug', 120);
            $table->json('body')->nullable();
            $table->longText('body_text')->nullable();
            $table->longText('search_text')->nullable(); // lower case, no accents
            $table->double('position')->default(0);
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['space_id', 'slug']);
        });

        // Every saved version, append-only.
        Schema::create('wiki_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->json('body')->nullable();
            $table->longText('body_text')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('summary', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['page_id', 'number']);
        });

        Schema::create('wiki_links', function (Blueprint $table) {
            $table->foreignId('from_page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->foreignId('to_page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->primary(['from_page_id', 'to_page_id']);
        });

        Schema::create('wiki_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('wiki_spaces')->cascadeOnDelete();
            $table->foreignId('page_id')->nullable()->constrained('wiki_pages')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['wiki_files', 'wiki_links', 'wiki_revisions', 'wiki_pages', 'wiki_space_members', 'wiki_spaces'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
