<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Close PDP": when, by whom and the summary ("Closed on 19.12.2025 by Oleh Shevchuk")
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdps', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('status');
            // _id: the JSON key closed_by is the closer itself ({id, name})
            $table->foreignId('closed_by_id')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->text('close_summary')->nullable()->after('closed_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('pdps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by_id');
            $table->dropColumn(['closed_at', 'close_summary']);
        });
    }
};
