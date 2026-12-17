<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin panel → Users sets a person's current level by hand: the level is the
     * starting level + closed skills + this adjustment (in skills, may be negative).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('level_adjustment')->default(0)->after('current_level_key');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('level_adjustment');
        });
    }
};
