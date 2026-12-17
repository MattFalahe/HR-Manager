<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who has answered a survey, kept apart from what they answered.
 *
 * This is how a member of an anonymous survey is held to one answer and how
 * the results count responses against the roster. Keyed on the pair alone,
 * with no counter and no time, so the order rows arrived in cannot be matched
 * against the responses.
 */
class CreateHrManagerSurveyParticipantsTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_survey_participants')) {
            return;
        }

        Schema::create('hr_manager_survey_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('survey_id');
            $table->unsignedBigInteger('user_id');

            $table->primary(['survey_id', 'user_id'], 'hr_survey_participants_pk');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
