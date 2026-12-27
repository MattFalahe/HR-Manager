<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which characters and corporations an account's finished months already
 * count, so that a new alt can add its own past to them without the rest being
 * worked out again.
 *
 * Empty for accounts built before this. Their next daily pass fills it in.
 */
class AddHrManagerCountedHistory extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_member_summaries') && !Schema::hasColumn('hr_manager_member_summaries', 'counted_history')) {
            Schema::table('hr_manager_member_summaries', function (Blueprint $table) {
                $table->json('counted_history')->nullable();
            });
        }
    }

    /** Forward-only: the released schema never drops columns. */
    public function down(): void
    {
        // no-op
    }
}
