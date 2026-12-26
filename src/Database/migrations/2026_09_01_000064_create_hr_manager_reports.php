<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reports members send from My Corp, and what was said about each.
 *
 * An issue is for everybody who works in HR, an incident for directors only.
 * They share a table because everything about them is the same except who may
 * read them. The two webhook categories are off on every existing webhook, as
 * every category is until somebody binds it.
 */
class CreateHrManagerReports extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_reports')) {
            Schema::create('hr_manager_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('corporation_id');
                $table->string('kind', 16);
                $table->string('status', 16)->default('new');
                $table->unsignedBigInteger('user_id');
                // The main when it was sent, so the report still has a name on
                // it if the account is ever removed from SeAT.
                $table->unsignedBigInteger('character_id')->nullable();
                $table->string('subject', 150);
                $table->string('about', 150)->nullable();
                $table->text('body');
                $table->boolean('awaiting_hr')->default(true);
                $table->boolean('member_unread')->default(false);
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->index(['corporation_id', 'kind', 'status'], 'hr_reports_corp_kind_status_idx');
                $table->index(['user_id', 'corporation_id'], 'hr_reports_user_corp_idx');
            });
        }

        if (!Schema::hasTable('hr_manager_report_messages')) {
            Schema::create('hr_manager_report_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('report_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('character_id')->nullable();
                $table->boolean('from_hr')->default(false);
                $table->text('body');
                $table->timestamps();

                $table->index('report_id', 'hr_report_messages_report_idx');
            });
        }

        if (!Schema::hasTable('hr_manager_webhook_configurations')) {
            return;
        }
        foreach (['notify_issue_reported', 'notify_incident_reported'] as $column) {
            if (!Schema::hasColumn('hr_manager_webhook_configurations', $column)) {
                Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) use ($column) {
                    $table->boolean($column)->default(false);
                });
            }
        }
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
