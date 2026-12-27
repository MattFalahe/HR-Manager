<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corp Health counts how many members of one corporation had a wallet warning
 * in the last 30 days. The history only had an index on the corporation and one
 * on the kind of event, so with a few hundred thousand warnings in it that
 * count read all of them and took most of ten seconds.
 *
 * The character is in the index as well, so the count never opens a row.
 */
class IndexHrManagerHistoryByCorporation extends Migration
{
    private const TABLE = 'hr_manager_member_history_events';
    private const INDEX = 'hr_history_corp_type_time_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || $this->exists()) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->index(['corporation_id', 'event_type', 'occurred_at', 'character_id'], self::INDEX);
        });
    }

    private function exists(): bool
    {
        return DB::select(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [DB::getDatabaseName(), DB::getTablePrefix() . self::TABLE, self::INDEX]
        ) !== [];
    }

    /** Forward-only: the released schema is never taken back. */
    public function down(): void
    {
        // no-op
    }
}
