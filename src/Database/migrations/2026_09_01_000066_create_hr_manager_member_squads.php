<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which SeAT squads a corporation shows its members on My Corp.
 *
 * Only the choice and a line of explanation live here. Who is in a squad and
 * who applied stays with SeAT. No foreign key on squads: that table is SeAT's,
 * and a squad deleted there must not be held back by a row of ours.
 */
class CreateHrManagerMemberSquads extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hr_manager_member_squads')) {
            return;
        }

        Schema::create('hr_manager_member_squads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('corporation_id');
            $table->unsignedInteger('squad_id');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['corporation_id', 'squad_id'], 'hr_member_squads_corp_squad_uq');
        });
    }

    /** Forward-only: the released schema never drops tables or columns. */
    public function down(): void
    {
        // no-op
    }
}
