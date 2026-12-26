<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A contract that hands a forbidden ship from a member to somebody.
 *
 * One row per contract and member. The contract itself belongs to SeAT; this
 * keeps what was judged and when, because SeAT may drop or change it later.
 */
class ShipFlag extends Model
{
    protected $table = 'hr_manager_ship_flags';

    public const KIND_OFFERED  = 'offered';    // the member's own contract
    public const KIND_ACCEPTED = 'accepted';   // somebody asked for the ship, the member gave it

    public const FOR_NEVER   = 'never';        // these ships are never allowed
    public const FOR_OUTSIDE = 'outside';      // somebody outside the alliance can get it

    public const OPEN      = 'open';
    public const SOLD      = 'sold';
    public const EXPIRED   = 'expired';
    public const WITHDRAWN = 'withdrawn';

    protected $fillable = [
        'contract_id',
        'character_id',
        'corporation_id',
        'kind',
        'contract_type',
        'ships',
        'for_corporation',
        'price',
        'buyout',
        'counterparty_id',
        'counterparty_name',
        'flagged_for',
        'state',
        'buyer_id',
        'buyer_name',
        'issued_at',
        'expires_at',
        'closed_at',
        'announced_at',
    ];

    protected $casts = [
        'contract_id'     => 'integer',
        'character_id'    => 'integer',
        'corporation_id'  => 'integer',
        'counterparty_id' => 'integer',
        'buyer_id'        => 'integer',
        'ships'           => 'array',
        'for_corporation' => 'boolean',
        'price'           => 'float',
        'buyout'          => 'float',
        'issued_at'       => 'datetime',
        'expires_at'      => 'datetime',
        'closed_at'       => 'datetime',
        'announced_at'    => 'datetime',
    ];

    /**
     * "Avatar, 2x Naglfar"
     *
     * @param mixed $ships the stored list, decoded or not
     */
    public static function shipList($ships): string
    {
        $ships = is_string($ships) ? json_decode($ships, true) : $ships;

        return implode(', ', array_map(
            fn ($ship) => ((int) $ship['quantity'] > 1 ? (int) $ship['quantity'] . 'x ' : '') . $ship['name'],
            is_array($ships) ? $ships : []
        ));
    }
}
