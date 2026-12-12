<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Who returned an entry to the owner and when: "Returned by Oleh Shevchuk · 09.11.2026"
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdp_skill_criterion_progress', function (Blueprint $table) {
            $table->foreignId('returned_by')->nullable()->after('curator_comment')->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable()->after('returned_by');
        });
    }

    public function down(): void
    {
        Schema::table('pdp_skill_criterion_progress', function (Blueprint $table) {
            $table->dropConstrainedForeignId('returned_by');
            $table->dropColumn('returned_at');
        });
    }
};
