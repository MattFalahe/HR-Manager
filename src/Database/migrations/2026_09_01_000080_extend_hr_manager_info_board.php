<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posts that show on the Overview tab of My Corp too, and posts for recruiters
 * instead of members, with a webhook category of their own so they never end up
 * in a channel members read. Every post there is stays one for members.
 */
class ExtendHrManagerInfoBoard extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_board_posts') && !Schema::hasColumn('hr_manager_board_posts', 'featured')) {
            Schema::table('hr_manager_board_posts', function (Blueprint $table) {
                $table->boolean('featured')->default(false)->after('pinned');
            });
        }

        if (Schema::hasTable('hr_manager_board_posts') && !Schema::hasColumn('hr_manager_board_posts', 'audience')) {
            Schema::table('hr_manager_board_posts', function (Blueprint $table) {
                $table->string('audience', 16)->default('members')->after('corporation_id');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations') && !Schema::hasColumn('hr_manager_webhook_configurations', 'notify_recruiter_post')) {
            Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                $table->boolean('notify_recruiter_post')->default(false);
            });
        }
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
