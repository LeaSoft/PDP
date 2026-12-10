<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Why is it blocked?" of a skill: required when it becomes Blocked, shown under its status. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdp_skills', function (Blueprint $table) {
            $table->string('blocked_reason', 500)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('pdp_skills', function (Blueprint $table) {
            $table->dropColumn('blocked_reason');
        });
    }
};
