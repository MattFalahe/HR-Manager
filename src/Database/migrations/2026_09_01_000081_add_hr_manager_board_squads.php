<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Info board posts for the members of some squads only, and two indexes for the
 * charts.
 *
 * The post itself says that it is not for everybody, and the table which squads
 * it is for. So a post whose squads can't be found is read by nobody, instead
 * of by the whole corporation.
 */
class AddHrManagerBoardSquads extends Migration
{
    /**
     * Both answer a question about one corporation that used to open far more
     * rows than it needed: who has left it, which reads every join and leave it
     * ever had and now never opens one, and what it was flagged for this year,
     * which read the flags of all years.
     */
    private const INDEXES = [
        'hr_mem_evt_corp_move_idx'      => ['hr_manager_membership_events', ['corporation_id', 'change_type', 'character_id', 'created_at']],
        'hr_donflag_corp_tier_time_idx' => ['hr_manager_donation_flags', ['corporation_id', 'tier', 'occurred_at']],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_board_post_squads')) {
            Schema::create('hr_manager_board_post_squads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('post_id');
                $table->unsignedBigInteger('squad_id');

                $table->unique(['post_id', 'squad_id'], 'hr_board_post_squads_uq');
                $table->index(['squad_id', 'post_id'], 'hr_board_post_squads_squad_idx');
            });
        }

        if (Schema::hasTable('hr_manager_board_posts') && !Schema::hasColumn('hr_manager_board_posts', 'squads_only')) {
            Schema::table('hr_manager_board_posts', function (Blueprint $table) {
                $table->boolean('squads_only')->default(false)->after('audience');
            });
        }

        foreach (self::INDEXES as $index => [$name, $columns]) {
            if (Schema::hasTable($name) && !$this->exists($name, $index)) {
                Schema::table($name, fn (Blueprint $table) => $table->index($columns, $index));
            }
        }
    }

    private function exists(string $table, string $index): bool
    {
        return DB::select(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [DB::getDatabaseName(), DB::getTablePrefix() . $table, $index]
        ) !== [];
    }

    /** Forward-only: the released schema never drops tables, columns or indexes. */
    public function down(): void
    {
        // no-op
    }
}
