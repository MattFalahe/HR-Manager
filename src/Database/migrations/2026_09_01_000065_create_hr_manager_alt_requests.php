<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members asking for one of their own characters to be invited to the corp.
 *
 * Kept apart from applications: the person is already in and known, so there is
 * no form to fill in and nothing to decide about them, only about the character.
 */
class CreateHrManagerAltRequests extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_alt_requests')) {
            Schema::create('hr_manager_alt_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('corporation_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('character_id');
                // The main when it was asked, so the request still says whose
                // it was if the account is ever removed from SeAT.
                $table->unsignedBigInteger('main_character_id')->nullable();
                $table->string('note', 500)->nullable();
                $table->string('status', 16)->default('new');
                $table->string('answer', 500)->nullable();
                $table->unsignedBigInteger('handled_by_user_id')->nullable();
                $table->unsignedBigInteger('handled_by_character_id')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->boolean('member_unread')->default(false);
                $table->timestamps();

                $table->index(['corporation_id', 'status'], 'hr_alt_requests_corp_status_idx');
                $table->index(['user_id', 'corporation_id'], 'hr_alt_requests_user_corp_idx');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations')
            && !Schema::hasColumn('hr_manager_webhook_configurations', 'notify_alt_requested')) {
            Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                $table->boolean('notify_alt_requested')->default(false);
            });
        }
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
