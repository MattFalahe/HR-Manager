<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per SeAT account: what the nightly member-stats pass knows about the
 * account as a whole rather than month by month.
 *
 * characters_hash is the set of characters the account had when its months
 * were last built in full. An alt added since brings its own past with it, so
 * a changed set rebuilds every month instead of only the recent ones.
 * coverage records how far back each source goes for this account, which the
 * page shows beside each figure so a short history is not read as a quiet one.
 */
class CreateHrManagerMemberSummariesTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_member_summaries')) {
            return;
        }

        Schema::create('hr_manager_member_summaries', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->unsignedBigInteger('user_id');
            $table->string('characters_hash', 64)->nullable();
            $table->json('coverage')->nullable();
            $table->timestamp('full_build_at')->nullable();
            $table->timestamp('computed_at')->nullable();

            $table->timestamps();

            $table->unique('user_id', 'hr_member_summaries_user_uq');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
