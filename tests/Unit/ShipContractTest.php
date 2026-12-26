<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\WebhookConfiguration;
use HrManager\Services\AccountCharacterResolver;
use HrManager\Services\DonationScanService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\ShipContractService;
use HrManager\Services\StandingsReferenceService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Forbidden ships on contracts: which contracts count, and who is told.
 */
class ShipContractTest extends TestCase
{
    private const CORP = 98000001;
    private const ALLIANCE = 99000001;

    private const MEMBER = 1001;   // the main
    private const ALT = 1002;      // theirs, also in the corp
    private const AWAY = 1003;     // theirs, flying for strangers
    private const ALLY = 2001;
    private const STRANGER = 2003;

    private const AVATAR = 11567;
    private const NAGLFAR = 19722;
    private const RHEA = 28844;
    private const RIFTER = 587;

    /** Who flies for whom: character => [corporation, alliance]. Missing means ESI gave nothing. */
    public array $flies = [
        self::MEMBER   => [self::CORP, self::ALLIANCE],
        self::ALT      => [self::CORP, self::ALLIANCE],
        self::AWAY     => [98000003, 99000003],
        self::ALLY     => [98000002, self::ALLIANCE],
        self::STRANGER => [98000003, 99000003],
    ];

    /** @var array<int, array{0: string, 1: string}> webhook name and message */
    public array $sent = [];
    public bool $delivers = true;

    private function world(): void
    {
        Rows::table('corporation_members', array_map(fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id], [self::MEMBER, self::ALT]));
        Rows::table('refresh_tokens', array_map(fn (int $id) => ['character_id' => $id, 'user_id' => 500, 'deleted_at' => null], [self::MEMBER, self::ALT, self::AWAY]));
        Rows::table('users', [['id' => 500, 'main_character_id' => self::MEMBER]]);
        Rows::table('invTypes', [
            ['typeID' => self::AVATAR, 'groupID' => 30, 'typeName' => 'Avatar'],
            ['typeID' => self::NAGLFAR, 'groupID' => 485, 'typeName' => 'Naglfar'],
            ['typeID' => self::RHEA, 'groupID' => 902, 'typeName' => 'Rhea'],
            ['typeID' => self::RIFTER, 'groupID' => 25, 'typeName' => 'Rifter'],
        ]);
        foreach (['hr_manager_settings', 'hr_manager_ship_flags', 'hr_manager_webhook_configurations', 'contract_details', 'contract_items'] as $table) {
            Rows::table($table, []);
        }
    }

    /** @param array<string, mixed> $contract what differs from a public contract put up an hour ago */
    private function contract(int $id, array $contract = [], array $ships = [self::AVATAR => 1], bool $offered = true): void
    {
        Rows::table('contract_details', array_merge(
            array_filter(Rows::all('contract_details'), fn (array $row) => $row['contract_id'] !== $id),
            [$contract + [
                'contract_id' => $id, 'issuer_id' => self::MEMBER, 'issuer_corporation_id' => self::CORP, 'assignee_id' => 0, 'acceptor_id' => 0,
                'type' => 'item_exchange', 'status' => 'outstanding', 'availability' => 'public', 'for_corporation' => 0,
                'date_issued' => Carbon::now()->subHour()->toDateTimeString(), 'date_expired' => Carbon::now()->addDays(13)->toDateTimeString(),
                'date_accepted' => null, 'date_completed' => null, 'price' => 90e9, 'reward' => 0, 'buyout' => 0,
            ]]
        ));
        $items = array_filter(Rows::all('contract_items'), fn (array $row) => $row['contract_id'] !== $id);
        foreach ($ships as $type => $quantity) {
            $items[] = ['contract_id' => $id, 'type_id' => $type, 'quantity' => $quantity, 'is_included' => $offered ? 1 : 0];
        }
        Rows::table('contract_items', array_values($items));
    }

    private function sold(int $to, string $when = '-10 minutes'): array
    {
        return ['status' => 'finished', 'acceptor_id' => $to, 'date_accepted' => Carbon::parse($when)->toDateTimeString()];
    }

    private function service(): ShipContractService
    {
        $names = new class($this) extends NameResolutionService {
            public function __construct(private ShipContractTest $world) {}

            public function resolveAffiliations(array $ids): array
            {
                return array_map(fn ($at) => ['corporation_id' => $at[0], 'alliance_id' => $at[1]], array_intersect_key($this->world->flies, array_flip($ids)));
            }

            public function resolveCorporationAlliances(array $ids): array
            {
                return array_intersect_key([98000001 => 99000001, 98000002 => 99000001, 98000003 => 99000003], array_flip($ids));
            }

            public function resolveEntityNames(array $ids): array
            {
                $out = [];
                foreach ($ids as $id) {
                    $out[$id] = ['name' => 'Name ' . $id, 'category' => $id > 99000000 ? 'alliance' : ($id > 98000000 ? 'corporation' : 'character')];
                }

                return $out;
            }

            public function getCharacterName(int $id): ?string
            {
                return 'Name ' . $id;
            }
        };
        $webhooks = new class($this) extends WebhookService {
            public function __construct(private ShipContractTest $world) {}

            public function sendDiscordWebhook(WebhookConfiguration $config, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                $this->world->sent[] = [(string) $config->name, (string) $embed['description']];

                return $this->world->delivers;
            }
        };
        Container::bind(NameResolutionService::class, $names);
        $accounts = new AccountCharacterResolver();
        Container::bind(AccountCharacterResolver::class, $accounts);

        return new ShipContractService(
            new DonationScanService($this->createStub(StandingsReferenceService::class), $names, $accounts),
            $names,
            $accounts,
            new NotificationService($webhooks)
        );
    }

    private function switchOn(string $rule = 'alliance', array $kinds = ShipContractService::DEFAULT_KINDS, string $when = '-2 hours'): void
    {
        $this->service()->configure(true, $kinds, $rule);
        $rows = Rows::all('hr_manager_settings');
        foreach ($rows as &$row) {
            if ($row['key'] === ShipContractService::SETTING_SINCE) {
                $row['value'] = Carbon::parse($when)->toDateTimeString();
            }
        }
        Rows::table('hr_manager_settings', $rows);
    }

    /** @return array<int, string> contract => state */
    private function flags(): array
    {
        $flags = array_column(Rows::all('hr_manager_ship_flags'), 'state', 'contract_id');
        ksort($flags);

        return $flags;
    }

    public function test_only_what_can_leave_the_alliance_counts(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1);
        $this->contract(2, ['availability' => 'personal', 'assignee_id' => self::ALLY]);
        $this->contract(3, ['availability' => 'personal', 'assignee_id' => self::STRANGER]);
        $this->contract(4, ['availability' => 'personal', 'assignee_id' => self::AWAY]);
        $this->contract(5, ['availability' => 'corporation', 'assignee_id' => self::CORP]);
        $this->contract(6, ['availability' => 'corporation', 'assignee_id' => 98000003]);
        $this->contract(7, ['availability' => 'alliance', 'assignee_id' => self::ALLIANCE]);
        $this->contract(8, ['availability' => 'alliance', 'assignee_id' => 99000003]);
        $this->contract(9, [], [self::RIFTER => 5]);
        $this->contract(10, [], [self::RHEA => 1]);
        $this->contract(11, ['type' => 'courier']);
        $this->contract(12, ['issuer_id' => self::STRANGER]);

        $this->service()->scan();
        $this->assertSame([1, 3, 6, 8], array_keys($this->flags()));

        // The next pass finds nothing new.
        $this->assertSame(0, $this->service()->scan()['flagged']);
        $this->assertCount(4, $this->flags());
    }

    public function test_never_means_not_in_the_alliance_either_but_an_own_alt_is_no_sale(): void
    {
        $this->world();
        $this->switchOn('never', ['freighter']);
        $this->contract(1);
        $this->contract(2, ['availability' => 'personal', 'assignee_id' => self::ALLY], [self::RHEA => 1]);
        $this->contract(3, ['availability' => 'personal', 'assignee_id' => self::AWAY], [self::RHEA => 1]);

        $this->service()->scan();
        $this->assertSame([2 => 'open'], $this->flags());
        $this->assertSame('never', Rows::all('hr_manager_ship_flags')[0]['flagged_for']);
    }

    public function test_what_was_finished_before_it_was_switched_on_is_left_alone(): void
    {
        $this->world();
        $this->switchOn();
        $old = ['date_issued' => Carbon::now()->subDays(10)->toDateTimeString()];
        $this->contract(1, $old);
        $this->contract(2, $old + $this->sold(self::STRANGER));
        $this->contract(3, $old + $this->sold(self::STRANGER, '-3 hours'));
        $this->contract(4, $old + ['date_expired' => Carbon::now()->subDay()->toDateTimeString()]);
        $this->contract(5, ['status' => 'deleted']);
        $this->contract(6, $this->sold(self::STRANGER) + ['issuer_corporation_id' => 98000009]);

        $this->service()->scan();
        $this->assertSame([1 => 'open', 2 => 'sold'], $this->flags());
    }

    public function test_changing_the_rule_starts_over_and_saving_it_unchanged_does_not(): void
    {
        $this->world();
        $this->switchOn();
        $since = fn () => array_column(Rows::all('hr_manager_settings'), 'value', 'key')[ShipContractService::SETTING_SINCE];
        $before = $since();

        $this->service()->configure(true, ShipContractService::DEFAULT_KINDS, 'alliance');
        $this->assertSame($before, $since());
        $this->service()->configure(true, ['titan', 'made up'], 'alliance');
        $this->assertNotSame($before, $since());
        $this->assertSame(['titan'], $this->service()->kinds());
    }

    public function test_giving_a_ship_to_somebody_who_asked_for_it_counts_and_asking_does_not(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1, ['issuer_id' => self::STRANGER, 'issuer_corporation_id' => 98000003, 'price' => 0, 'reward' => 85e9] + $this->sold(self::ALT), [self::AVATAR => 1], false);
        $this->contract(2, [], [self::AVATAR => 1], false);

        $this->service()->scan();
        $flags = Rows::all('hr_manager_ship_flags');
        $this->assertSame([1 => 'sold'], $this->flags());
        $this->assertSame(['accepted', self::ALT, self::STRANGER, 85e9], [$flags[0]['kind'], $flags[0]['character_id'], $flags[0]['counterparty_id'], (float) $flags[0]['price']]);
    }

    public function test_it_waits_while_nobody_knows_who_the_buyer_flies_for(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1, ['availability' => 'personal', 'assignee_id' => self::STRANGER]);
        $this->contract(2);
        $flies = $this->flies;
        unset($this->flies[self::STRANGER]);

        $this->assertSame([1, 1], [($r = $this->service()->scan())['waiting'], $r['flagged']]);
        $this->assertSame([2], array_keys($this->flags()));

        $this->flies = $flies;
        $this->assertSame([0, 1], [($r = $this->service()->scan())['waiting'], $r['flagged']]);
    }

    public function test_it_follows_what_becomes_of_a_contract(): void
    {
        $this->world();
        $this->switchOn();
        foreach ([1, 2, 3] as $id) {
            $this->contract($id);
        }
        $this->service()->scan();
        $this->contract(1, $this->sold(self::STRANGER));
        $this->contract(2, ['status' => 'cancelled']);
        $this->contract(3, ['date_expired' => Carbon::now()->subMinute()->toDateTimeString()]);
        $this->service()->scan();

        $this->assertSame([1 => 'sold', 2 => 'withdrawn', 3 => 'expired'], $this->flags());
        $this->assertSame('Name 2003', array_column(Rows::all('hr_manager_ship_flags'), 'buyer_name', 'contract_id')[1]);
    }

    // ---- Who is told

    private function webhook(int $id, string $since, ?int $corp = null): array
    {
        return ['id' => $id, 'name' => 'hook ' . $id, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => $corp, 'notify_ship_contract' => 1, 'ship_contract_since' => Carbon::parse($since)->toDateTimeString()];
    }

    private function scanAndAnnounce(): int
    {
        $service = $this->service();
        $before = array_column(Rows::all('hr_manager_ship_flags'), 'state', 'contract_id');
        $service->scan();

        // The database would have stamped them.
        $now = Carbon::now()->toDateTimeString();
        Rows::table('hr_manager_ship_flags', array_map(function (array $row) use ($before, $now) {
            $row['created_at'] ??= $now;
            if (($before[$row['contract_id']] ?? $row['state']) !== $row['state']) {
                $row['updated_at'] = $now;
            }

            return $row + ['updated_at' => $row['created_at']];
        }, Rows::all('hr_manager_ship_flags')));

        return $service->announce();
    }

    public function test_one_message_per_person_to_the_webhooks_that_listen_and_only_once(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1, [], [self::AVATAR => 1, self::NAGLFAR => 2]);
        $this->contract(2, ['issuer_id' => self::ALT, 'availability' => 'personal', 'assignee_id' => self::STRANGER, 'price' => 0, 'for_corporation' => 1]);
        $this->contract(3, ['type' => 'auction', 'price' => 1e9, 'buyout' => 5e9] + $this->sold(self::STRANGER));
        Rows::table('hr_manager_webhook_configurations', [
            $this->webhook(1, '-1 day'), $this->webhook(2, '+1 hour'), $this->webhook(3, '-1 day', 98000009),
        ]);

        $this->assertSame(3, $this->scanAndAnnounce());
        $this->assertSame(['hook 1'], array_column($this->sent, 0));
        $message = $this->sent[0][1];
        $this->assertStringContainsString('**Name 1001** has 3 contracts with a forbidden ship', $message);
        $this->assertStringContainsString('**Avatar, 2x Naglfar** for 90,000,000,000 ISK, open to everybody', $message);
        $this->assertStringContainsString('for nothing, offered to **Name 2003** (outside the alliance)', $message);
        $this->assertStringContainsString(', by Name 1002, in the name of their corp. Still up until', $message);
        $this->assertStringContainsString('up for auction from 1,000,000,000 ISK, buyout 5,000,000,000 ISK', $message);
        $this->assertStringContainsString('Accepted by **Name 2003**', $message);

        $this->assertSame(0, $this->scanAndAnnounce());
        $this->assertCount(1, $this->sent);
    }

    /** The ship is gone, which is worth more than that it was up. */
    public function test_the_same_channel_hears_when_somebody_accepts_it(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1);
        $this->contract(2);
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, '-1 day')]);
        $this->assertSame(2, $this->scanAndAnnounce());

        Carbon::setTestNow(Carbon::now()->addMinutes(30));
        $this->contract(1, $this->sold(self::STRANGER));
        $this->contract(2, ['status' => 'cancelled']);
        $this->contract(3);
        $this->assertSame(2, $this->scanAndAnnounce(), 'one is new, one was accepted, and one taken down again is no news');
        $this->assertCount(3, $this->sent);
        $this->assertStringContainsString('has a contract with a forbidden ship', $this->sent[1][1]);
        $this->assertStringContainsString('Somebody accepted a contract with a forbidden ship from **Name 1001**', $this->sent[2][1]);
        $this->assertStringContainsString('Accepted by **Name 2003** on ', $this->sent[2][1]);

        Carbon::setTestNow(Carbon::now()->addMinutes(15));
        $this->assertSame(0, $this->scanAndAnnounce());
    }

    /** Flagged before anybody listened: that it was up is old, that it is gone is not. */
    public function test_a_channel_added_later_still_hears_of_an_acceptance(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1);
        $this->contract(2);
        $this->assertSame(0, $this->scanAndAnnounce());

        Carbon::setTestNow(Carbon::now()->addHour());
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, 'now')]);
        $this->assertSame(0, $this->scanAndAnnounce());

        Carbon::setTestNow(Carbon::now()->addMinutes(15));
        $this->contract(1, $this->sold(self::STRANGER));
        $this->delivers = false;
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->delivers = true;
        Carbon::setTestNow(Carbon::now()->addMinutes(15));
        $this->assertSame(1, $this->scanAndAnnounce(), 'it was down the first time');
        $this->assertStringContainsString('Somebody accepted', end($this->sent)[1]);
    }

    public function test_a_failed_message_is_tried_again_and_a_switched_off_one_is_not(): void
    {
        $this->world();
        $this->switchOn();
        $this->contract(1);
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, '-1 day')]);
        $this->delivers = false;
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->delivers = true;
        $this->assertSame(1, $this->scanAndAnnounce());

        $this->contract(2);
        $settings = Rows::all('hr_manager_settings');
        Rows::table('hr_manager_settings', array_merge($settings, [['key' => 'enable_webhooks', 'value' => '0', 'type' => 'boolean']]));
        $this->assertSame(0, $this->scanAndAnnounce());
        Rows::table('hr_manager_settings', $settings);
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->assertCount(2, $this->flags());
    }
}
