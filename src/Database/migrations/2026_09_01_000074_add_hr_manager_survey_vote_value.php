<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How much each person's answer to a survey counts for: the same for
 * everybody, by their characters in the corporation or by what they bring in.
 *
 * vote_value is what a named answer was worth when the survey closed. An
 * anonymous answer never gets one, because an unusual value next to it would
 * say whose it is: vote_result keeps the weighted shares of the whole survey.
 *
 * Surveys from before this count everybody the same, as they did.
 */
class AddHrManagerSurveyVoteValue extends Migration
{
    public function up(): void
    {
        $this->add('hr_manager_surveys', 'vote_kind', fn (Blueprint $table) => $table->string('vote_kind', 20)->default('equal'));
        $this->add('hr_manager_surveys', 'vote_max', fn (Blueprint $table) => $table->unsignedSmallInteger('vote_max')->nullable());
        $this->add('hr_manager_surveys', 'vote_result', fn (Blueprint $table) => $table->json('vote_result')->nullable());
        $this->add('hr_manager_survey_responses', 'vote_value', fn (Blueprint $table) => $table->decimal('vote_value', 6, 1)->nullable());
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
