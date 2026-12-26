<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discord messages about flagged ISK transfers, and what a flag now has to say
 * about itself: how the ISK moved, and why it was flagged.
 *
 * What was announced has a table of its own instead of a column on the flag.
 * Changing the criteria throws every flag away and finds them again, and a
 * message that went out once must not go out again for that.
 */
class AddHrManagerTransferAlerts extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_donation_flags')) {
            if (!Schema::hasColumn('hr_manager_donation_flags', 'kind')) {
                Schema::table('hr_manager_donation_flags', function (Blueprint $table) {
                    $table->string('kind', 16)->default('donation');          // donation | trade
                });
            }
            if (!Schema::hasColumn('hr_manager_donation_flags', 'flagged_for')) {
                Schema::table('hr_manager_donation_flags', function (Blueprint $table) {
                    $table->string('flagged_for', 16)->default('standing');   // standing | outside
                });
            }
        }

        if (!Schema::hasTable('hr_manager_transfer_alerts')) {
            Schema::create('hr_manager_transfer_alerts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('character_id');
                $table->unsignedBigInteger('journal_id');
                $table->timestamps();

                $table->unique(['character_id', 'journal_id'], 'hr_transfer_alerts_journal_uniq');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations')) {
            if (!Schema::hasColumn('hr_manager_webhook_configurations', 'notify_hostile_transfer')) {
                Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                    $table->boolean('notify_hostile_transfer')->default(false);
                });
            }
            // When this webhook started listening. Nothing from before it is sent.
            if (!Schema::hasColumn('hr_manager_webhook_configurations', 'hostile_transfer_since')) {
                Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                    $table->timestamp('hostile_transfer_since')->nullable();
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
