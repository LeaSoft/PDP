<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Why it matters" of a skill: copied from the skill template into the PDP.
 * Template skills keep it in pdp_templates.data (skills.*.why).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdp_skills', function (Blueprint $table) {
            $table->text('why')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('pdp_skills', function (Blueprint $table) {
            $table->dropColumn('why');
        });
    }
};
