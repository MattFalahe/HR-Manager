<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two webhook categories for surveys: one announces a survey to members when
 * it opens, the other tells directors it has closed and the results are in.
 * Off on every existing webhook, as every category is until somebody binds it.
 */
class AddHrManagerSurveyWebhookCategories extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_webhook_configurations')) {
            return;
        }

        foreach (['notify_survey_opened', 'notify_survey_closed'] as $column) {
            if (!Schema::hasColumn('hr_manager_webhook_configurations', $column)) {
                Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) use ($column) {
                    $table->boolean($column)->default(false);
                });
            }
        }
    }

    /** Forward-only: the released schema never drops columns. */
    public function down(): void
    {
        // no-op
    }
}
