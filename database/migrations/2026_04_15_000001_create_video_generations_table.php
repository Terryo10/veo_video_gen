<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('prompt');
            $table->string('negative_prompt')->nullable();
            $table->string('model')->default('veo-2.0-generate-preview');
            $table->unsignedTinyInteger('duration_seconds')->default(8);
            $table->string('aspect_ratio')->default('16:9');
            $table->string('resolution')->default('1080p');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->string('operation_name')->nullable();   // Google long-running operation ID
            $table->string('video_path')->nullable();        // stored local path
            $table->string('video_url')->nullable();         // public URL
            $table->string('thumbnail_path')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('poll_attempts')->default(0);
            $table->timestamp('generation_started_at')->nullable();
            $table->timestamp('generation_completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_generations');
    }
};
