<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drafts and the "Why is it blocked?" reason.
 *
 * A draft is a PDP owned by its creator (user_id = creator) and visible only to
 * them. The person chosen in "PDP for" and the chosen mentors are kept in
 * draft_owner_id / draft_mentor_ids, so nobody else sees the draft. Publishing
 * moves user_id to draft_owner_id and turns draft_mentor_ids into curators.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdps', function (Blueprint $table) {
            $table->foreignId('creator_id')->nullable()->after('user_id')
                ->constrained('users')->nullOnDelete();
            $table->boolean('is_draft')->default(false)->after('status');
            $table->foreignId('draft_owner_id')->nullable()->after('is_draft')
                ->constrained('users')->nullOnDelete();
            $table->json('draft_mentor_ids')->nullable()->after('draft_owner_id');
            $table->string('blocked_reason', 500)->nullable()->after('draft_mentor_ids');
        });

        // Existing PDPs were created by their owners
        DB::table('pdps')->whereNull('creator_id')->update(['creator_id' => DB::raw('user_id')]);
    }

    public function down(): void
    {
        Schema::table('pdps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('creator_id');
            $table->dropConstrainedForeignId('draft_owner_id');
            $table->dropColumn(['is_draft', 'draft_mentor_ids', 'blocked_reason']);
        });
    }
};
