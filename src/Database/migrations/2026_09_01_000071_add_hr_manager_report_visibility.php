<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who may read what is written on a report: everybody on it, only the people
 * who handle reports, or only whoever wrote it.
 *
 * What was written before this was all written to the member, which is what the
 * default says.
 */
class AddHrManagerReportVisibility extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_report_messages') && !Schema::hasColumn('hr_manager_report_messages', 'visibility')) {
            Schema::table('hr_manager_report_messages', function (Blueprint $table) {
                $table->string('visibility', 8)->default('public');
            });
        }
    }

    /** Forward-only: the released schema never drops columns. */
    public function down(): void
    {
        // no-op
    }
}
