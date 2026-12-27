<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The questions of a survey, in order. A "section" row is a heading with no
 * answer, for grouping the questions under it.
 */
class CreateHrManagerSurveyQuestionsTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_survey_questions')) {
            return;
        }

        Schema::create('hr_manager_survey_questions', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->unsignedBigInteger('survey_id');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('type', 16);
            $table->string('prompt', 500);
            $table->string('help', 500)->nullable();
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);

            $table->timestamps();

            $table->index(['survey_id', 'position'], 'hr_survey_questions_survey_pos_idx');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
