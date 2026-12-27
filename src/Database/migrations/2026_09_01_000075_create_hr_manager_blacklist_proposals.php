<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Characters a recruiter proposes for the blacklist. Nothing here is on the
 * blacklist: that happens in hr_manager_watchlist_entries once somebody has
 * approved.
 */
class CreateHrManagerBlacklistProposals extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_blacklist_proposals')) {
            Schema::create('hr_manager_blacklist_proposals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('main_character_id')->nullable();
                // Empty means every corporation, as on a blacklist entry.
                $table->unsignedBigInteger('corporation_id')->nullable();
                // One player with their alts, the first character being the
                // main, or several people who have nothing to do with each other.
                $table->boolean('one_player')->default(true);
                $table->json('characters');
                $table->string('severity', 10)->default('medium');
                $table->text('reason');
                $table->string('status', 20)->default('waiting');
                $table->text('answer')->nullable();
                $table->unsignedBigInteger('handled_by_user_id')->nullable();
                $table->unsignedBigInteger('handled_by_character_id')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->boolean('unread')->default(false);
                $table->timestamps();

                $table->index(['status', 'corporation_id'], 'hr_bl_proposals_status_corp_idx');
                $table->index(['user_id', 'status'], 'hr_bl_proposals_user_status_idx');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations') && !Schema::hasColumn('hr_manager_webhook_configurations', 'notify_blacklist_proposed')) {
            Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                $table->boolean('notify_blacklist_proposed')->default(false);
            });
        }
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
