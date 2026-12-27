<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Answers from people who leave before a survey closes do not count.
 *
 * member_key is how an anonymous answer is found again if its author leaves: a
 * keyed hash, held only while the survey is open and erased when it closes.
 * Named answers are kept and marked instead. The survey remembers how many
 * answers were deleted and how many people were in the corporation when it
 * closed, so its turnout does not drift as people join and leave afterwards.
 *
 * Surveys that closed before this keep every answer they had.
 */
class AddHrManagerSurveyLeavers extends Migration
{
    public function up(): void
    {
        $this->add('hr_manager_survey_responses', 'member_key', fn (Blueprint $table) => $table->char('member_key', 64)->nullable());
        $this->add('hr_manager_survey_responses', 'left_before_close', fn (Blueprint $table) => $table->boolean('left_before_close')->default(false));
        $this->add('hr_manager_surveys', 'answers_dropped', fn (Blueprint $table) => $table->unsignedInteger('answers_dropped')->nullable());
        $this->add('hr_manager_surveys', 'roster_at_close', fn (Blueprint $table) => $table->unsignedInteger('roster_at_close')->nullable());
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
