<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_generation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('path');               // storage path
            $table->string('mime_type');
            $table->unsignedBigInteger('file_size');
            $table->string('role')->default('reference'); // reference | style | subject
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_images');
    }
};
