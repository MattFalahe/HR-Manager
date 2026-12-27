<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forbidden ships members put on contract, and the webhook category for them.
 */
class AddHrManagerShipFlags extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_manager_ship_flags')) {
            Schema::create('hr_manager_ship_flags', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contract_id');
                $table->unsignedBigInteger('character_id');              // the member who gives the ship
                $table->unsignedBigInteger('corporation_id');
                $table->string('kind', 16);                              // offered | accepted
                $table->string('contract_type', 16);                     // item_exchange | auction
                $table->json('ships');
                $table->boolean('for_corporation')->default(false);
                $table->decimal('price', 20, 2)->nullable();
                $table->decimal('buyout', 20, 2)->nullable();
                $table->unsignedBigInteger('counterparty_id')->nullable(); // null = public
                $table->string('counterparty_name')->nullable();
                $table->string('flagged_for', 16);                       // never | outside
                $table->string('state', 16);                             // open | sold | expired | withdrawn
                $table->unsignedBigInteger('buyer_id')->nullable();
                $table->string('buyer_name')->nullable();
                $table->dateTime('issued_at');
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('closed_at')->nullable();
                $table->dateTime('announced_at')->nullable();
                $table->timestamps();

                $table->unique(['contract_id', 'character_id'], 'hr_ship_flags_contract_uniq');
                $table->index('character_id', 'hr_ship_flags_character_idx');
                $table->index('issued_at', 'hr_ship_flags_issued_idx');
            });
        }

        if (Schema::hasTable('hr_manager_webhook_configurations')) {
            if (!Schema::hasColumn('hr_manager_webhook_configurations', 'notify_ship_contract')) {
                Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                    $table->boolean('notify_ship_contract')->default(false);
                });
            }
            // When this webhook started listening. Nothing from before it is sent.
            if (!Schema::hasColumn('hr_manager_webhook_configurations', 'ship_contract_since')) {
                Schema::table('hr_manager_webhook_configurations', function (Blueprint $table) {
                    $table->timestamp('ship_contract_since')->nullable();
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
