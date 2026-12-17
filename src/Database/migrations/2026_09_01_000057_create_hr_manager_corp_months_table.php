<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per corporation and calendar month: the corporation's own figures,
 * for the numbers shown above a survey and on the members' page.
 *
 * Kills and losses count every killmail SeAT holds for the corporation, which
 * is only what the tokens on this server fetched. ISK in and out come from the
 * corporation wallet with transfers between its own divisions left out, since
 * each of those is the same ISK counted once leaving and once arriving. PvE
 * ISK and mining are the sum of the members' own rows, so they cover
 * registered members only.
 */
class CreateHrManagerCorpMonthsTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_corp_months')) {
            return;
        }

        Schema::create('hr_manager_corp_months', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->bigInteger('corporation_id');
            $table->date('month');

            $table->unsignedInteger('kills')->default(0);
            $table->unsignedInteger('losses')->default(0);
            $table->decimal('isk_in', 24, 2)->default(0);
            $table->decimal('isk_out', 24, 2)->default(0);
            $table->decimal('pve_isk', 24, 2)->default(0);
            $table->decimal('mined_m3', 24, 2)->default(0);
            $table->decimal('mined_isk', 24, 2)->default(0);
            $table->unsignedInteger('active_members')->default(0);

            // Income and spending by wallet entry type.
            $table->json('details')->nullable();

            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['corporation_id', 'month'], 'hr_corp_months_corp_month_uq');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
