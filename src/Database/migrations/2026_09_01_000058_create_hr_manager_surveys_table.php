<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Surveys HR runs for one corporation's members.
 *
 * anonymous is chosen when the survey is made and cannot change once anybody
 * has answered: members answer on the strength of it. numbers_snapshot is the
 * corporation's figures as members saw them above the survey, frozen when it
 * closes so the results keep showing what people were looking at.
 */
class CreateHrManagerSurveysTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_surveys')) {
            return;
        }

        Schema::create('hr_manager_surveys', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->bigInteger('corporation_id');
            $table->string('title', 150);
            $table->text('intro')->nullable();

            $table->boolean('anonymous')->default(true);
            $table->string('status', 16)->default('draft');
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();

            $table->boolean('show_numbers')->default(true);
            $table->unsignedSmallInteger('numbers_year')->nullable();
            $table->boolean('share_results')->default(false);

            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('opened_notified_at')->nullable();
            $table->timestamp('closed_notified_at')->nullable();
            $table->json('numbers_snapshot')->nullable();

            $table->timestamps();

            $table->index(['corporation_id', 'status'], 'hr_surveys_corp_status_idx');
            $table->index(['status', 'closes_at'], 'hr_surveys_status_closes_idx');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
