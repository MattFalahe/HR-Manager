<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Technical issues can go to a channel of their own. The report itself needs
 * nothing new: its kind is a plain string.
 */
class AddHrManagerTechnicalReports extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_webhook_configurations') && !Schema::hasColumn('hr_manager_webhook_configurations', 'notify_technical_reported')) {
            Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                $table->boolean('notify_technical_reported')->default(false);
            });
        }
    }

    /** Forward-only: the released schema never drops columns. */
    public function down(): void
    {
        // no-op
    }
}
