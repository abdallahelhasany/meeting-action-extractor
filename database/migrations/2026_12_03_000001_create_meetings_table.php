<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->date('meeting_date');
            $table->json('participants')->nullable();
            $table->string('source_name')->nullable();
            $table->longText('transcript');
            $table->string('analyzer', 60)->nullable();
            $table->string('analysis_status', 16)->default('pending');
            $table->text('analysis_error')->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'meeting_date']);
        });

        Schema::create('meeting_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('speaker')->nullable();
            $table->text('text');

            $table->unique(['meeting_id', 'number']);
        });

        Schema::create('extracted_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->text('text');
            $table->string('owner')->nullable();
            $table->date('due_date')->nullable();
            $table->string('due_phrase')->nullable();
            $table->unsignedInteger('source_line')->nullable();
            $table->string('origin', 16)->default('extracted');
            $table->boolean('is_edited')->default(false);
            $table->json('original')->nullable();
            $table->unsignedTinyInteger('confidence')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['meeting_id', 'kind']);
            $table->index(['meeting_id', 'source_line']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracted_items');
        Schema::dropIfExists('meeting_lines');
        Schema::dropIfExists('meetings');
    }
};
