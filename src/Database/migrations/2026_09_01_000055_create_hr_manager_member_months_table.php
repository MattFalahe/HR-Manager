<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per SeAT account, corporation and calendar month: what that person's
 * characters did while they were in that corporation.
 *
 * Written by the nightly member-stats pass and only ever read by pages, so the
 * members' page and a survey's numbers cost a handful of indexed reads however
 * long somebody's history is. Kills and losses go by the corporation recorded
 * on the killmail; PvE ISK and mining go by the character's corporation
 * history, because neither the wallet journal nor the mining ledger says which
 * corporation a character was in at the time.
 */
class CreateHrManagerMemberMonthsTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_member_months')) {
            return;
        }

        Schema::create('hr_manager_member_months', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->unsignedBigInteger('user_id');
            $table->bigInteger('corporation_id');
            $table->date('month');

            $table->unsignedInteger('kills')->default(0);
            $table->unsignedInteger('final_blows')->default(0);
            $table->unsignedInteger('losses')->default(0);
            $table->decimal('pve_isk', 20, 2)->default(0);
            $table->decimal('mined_m3', 20, 2)->default(0);
            $table->decimal('mined_isk', 20, 2)->default(0);

            // Highlights that need more than a sum: the month's biggest kill
            // and worst loss, and where the PvE and mining happened.
            $table->json('details')->nullable();

            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'corporation_id', 'month'], 'hr_member_months_user_corp_month_uq');
            $table->index(['corporation_id', 'month'], 'hr_member_months_corp_month_idx');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
