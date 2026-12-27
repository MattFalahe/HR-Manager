<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhook category that pings an application's handlers when its status changes.
 *
 * Apart from the note category: a note is one colleague talking to the others,
 * a status change is news about the applicant, and not everybody wants both.
 */
class AddHrManagerHandlerStatusCategory extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_webhook_configurations')
            || Schema::hasColumn('hr_manager_webhook_configurations', 'notify_handler_status')) {
            return;
        }

        Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
            $table->boolean('notify_handler_status')->default(false);
        });
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
