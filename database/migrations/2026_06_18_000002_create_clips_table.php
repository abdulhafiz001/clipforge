<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('clip_number');
            $table->string('title');
            $table->decimal('start_time', 10, 3);
            $table->decimal('end_time', 10, 3);
            $table->decimal('duration', 10, 3);
            $table->string('file_path', 500)->nullable();
            $table->string('captioned_file_path', 500)->nullable();
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('caption_style')->default('none');
            $table->boolean('caption_applied')->default(false);
            $table->text('social_caption')->nullable();
            $table->text('social_description')->nullable();
            $table->text('hashtags')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedTinyInteger('render_progress')->default(0);
            $table->text('why_this_clip')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clips');
    }
};
