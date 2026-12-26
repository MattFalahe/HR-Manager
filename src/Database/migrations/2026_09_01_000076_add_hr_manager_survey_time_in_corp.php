<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How long people and their alts have been in the corporation, as far as a
 * survey needs it.
 *
 * alt_days is the rule a survey opened with: how many days an alt had to be in
 * the corporation by then to add to a vote. Without one, every alt counts.
 *
 * member_since is when the author of a named answer first joined, kept as the
 * survey closes. An anonymous answer never gets it, because a date is enough to
 * say whose it is.
 */
class AddHrManagerSurveyTimeInCorp extends Migration
{
    public function up(): void
    {
        $this->add('hr_manager_surveys', 'alt_days', fn (Blueprint $table) => $table->unsignedSmallInteger('alt_days')->nullable());
        $this->add('hr_manager_survey_responses', 'member_since', fn (Blueprint $table) => $table->date('member_since')->nullable());
    }

    private function add(string $table, string $column, \Closure $define): void
    {
        if (Schema::hasTable($table) && !Schema::hasColumn($table, $column)) {
            Schema::table($table, $define);
        }
    }

    /** Forward-only: the released schema never drops columns. */
    public function down(): void
    {
        // no-op
    }
}
