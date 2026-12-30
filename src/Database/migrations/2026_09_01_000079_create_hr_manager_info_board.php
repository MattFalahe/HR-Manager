<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The info board on My Corp: the posts, and how far down each member has read.
 */
class CreateHrManagerInfoBoard extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_board_posts')) {
            Schema::create('hr_manager_board_posts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('corporation_id');
                $table->string('title', 150);
                $table->text('body');
                $table->boolean('pinned')->default(false);
                // The last day members see it. Empty: until somebody deletes it.
                $table->date('shows_until')->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->unsignedBigInteger('created_by_character_id')->nullable();
                // Only when the title or the text changed.
                $table->timestamp('edited_at')->nullable();
                $table->unsignedBigInteger('edited_by_character_id')->nullable();
                $table->timestamps();

                $table->index(['corporation_id', 'shows_until'], 'hr_board_posts_corp_until_idx');
            });
        }

        if (!Schema::hasTable('hr_manager_board_reads')) {
            Schema::create('hr_manager_board_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('corporation_id');
                // Posts are only ever added, so everything up to this one was
                // on the board when they last opened it.
                $table->unsignedBigInteger('last_post_id')->default(0);
                $table->timestamp('seen_at')->nullable();

                $table->unique(['user_id', 'corporation_id'], 'hr_board_reads_user_corp_uq');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations') && !Schema::hasColumn('hr_manager_webhook_configurations', 'notify_board_post')) {
            Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                $table->boolean('notify_board_post')->default(false);
            });
        }
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
