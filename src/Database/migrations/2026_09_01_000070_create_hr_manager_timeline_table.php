<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What happened to a survey or a report, who did it and why.
 *
 * A table of its own rather than the activity log: that one is pruned after
 * 180 days and is read by people who may not open the report an entry is
 * about, and a reason here can say what is in it.
 */
class CreateHrManagerTimelineTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_timeline')) {
            return;
        }

        Schema::create('hr_manager_timeline', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->string('event', 32);
            // Null when nobody did it: a survey that opened at its own date.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('character_id')->nullable();
            $table->string('old_value', 64)->nullable();
            $table->string('new_value', 64)->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id'], 'hr_timeline_subject_idx');
        });
    }

    /** Forward-only: the released schema never drops tables. */
    public function down(): void
    {
        // no-op
    }
}
