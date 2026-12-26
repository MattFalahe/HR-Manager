<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One member's answers to one survey.
 *
 * For an anonymous survey nothing in a row can lead back to the person: no
 * user_id, no time, and a random key rather than a counter, because a counter
 * or a timestamp would line a response up with the participants table, which
 * does name who answered. The answers sit in the row itself for the same
 * reason; a separate answers table would number them in the order they came.
 */
class CreateHrManagerSurveyResponsesTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_survey_responses')) {
            return;
        }

        Schema::create('hr_manager_survey_responses', function (Blueprint $table) {
            $table->char('id', 36)->primary();

            $table->unsignedBigInteger('survey_id');
            // Named surveys only.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('character_id')->nullable();

            $table->json('answers');

            // Named surveys only.
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('changed_at')->nullable();

            $table->index('survey_id', 'hr_survey_responses_survey_idx');
            $table->unique(['survey_id', 'user_id'], 'hr_survey_responses_survey_user_uq');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
