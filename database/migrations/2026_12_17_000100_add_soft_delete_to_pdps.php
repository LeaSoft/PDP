<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Delete PDP": the plan is hidden, not erased; admins see who deleted it, why,
// and can restore it (Admin panel → Deleted)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdps', function (Blueprint $table) {
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            $table->string('delete_reason', 32)->nullable()->after('deleted_by_id');
            $table->text('delete_comment')->nullable()->after('delete_reason');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('pdps', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropConstrainedForeignId('deleted_by_id');
            $table->dropColumn(['delete_reason', 'delete_comment']);
            $table->dropSoftDeletes();
        });
    }
};
