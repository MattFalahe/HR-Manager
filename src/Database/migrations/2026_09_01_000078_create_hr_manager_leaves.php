<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leave of absence with a first and a last day: what members ask for on My
 * Corp, and what a director sets on the player page from here on. Leave that
 * was set before this table existed stays in hr_manager_player_status alone,
 * and nothing here touches it.
 */
class CreateHrManagerLeaves extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_leaves')) {
            Schema::create('hr_manager_leaves', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('corporation_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('main_character_id')->nullable();
                $table->date('starts_on');
                // Only a director can leave the end open.
                $table->date('ends_on')->nullable();
                $table->text('reason')->nullable();
                $table->string('status', 20)->default('new');
                // Set on the player page, without anybody having asked.
                $table->boolean('by_hr')->default(false);
                $table->text('answer')->nullable();
                $table->unsignedBigInteger('handled_by_user_id')->nullable();
                $table->unsignedBigInteger('handled_by_character_id')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamp('started_at')->nullable();
                // The first day they were expected again. Inactivity counts from here.
                $table->date('back_on')->nullable();
                $table->boolean('member_unread')->default(false);
                $table->timestamps();

                $table->index(['status', 'corporation_id'], 'hr_leaves_status_corp_idx');
                $table->index(['user_id', 'corporation_id', 'status'], 'hr_leaves_user_corp_status_idx');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations') && !Schema::hasColumn('hr_manager_webhook_configurations', 'notify_leave_requested')) {
            Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                $table->boolean('notify_leave_requested')->default(false);
            });
        }
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
