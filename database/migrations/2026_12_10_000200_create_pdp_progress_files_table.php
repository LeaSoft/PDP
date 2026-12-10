<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Images and files attached to a progress entry (stored on the private disk). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdp_progress_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('progress_id')->constrained('pdp_skill_criterion_progress')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('path');
            $table->string('mime', 127);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdp_progress_files');
    }
};
