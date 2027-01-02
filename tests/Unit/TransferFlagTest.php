<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\WebhookConfiguration;
use HrManager\Services\AccountCharacterResolver;
use HrManager\Services\DonationScanService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\StandingsAdminService;
use HrManager\Services\StandingsReferenceService;
use HrManager\Services\TransferAlertService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * ISK between members and hostile entities: who gets flagged, and who is told.
 */
class TransferFlagTest extends TestCase
{
    private const CORP = 98000001;
    private const ALLIANCE = 99000001;
    private const FRIENDS = 99000002;
    private const STRANGERS = 99000003;

    private const MEMBER = 1001;   // the main
    private const ALT = 1002;      // theirs, also in the corp
    private const AWAY = 1003;     // theirs, flying for strangers
    private const ALLY = 2001;
    private const FRIEND = 2002;
    private const STRANGER = 2003;
    private const RATED = 2004;    // in the alliance, and rated terrible by name

    /** Who flies for whom: character => [corporation, alliance]. Missing means ESI gave nothing. */
    public array $flies = [
        self::MEMBER   => [self::CORP, self::ALLIANCE],
        self::ALT      => [self::CORP, self::ALLIANCE],
        self::AWAY     => [98000003, self::STRANGERS],
        self::ALLY     => [98000002, self::ALLIANCE],
        self::FRIEND   => [98000004, self::FRIENDS],
        self::STRANGER => [98000003, self::STRANGERS],
        self::RATED    => [98000002, self::ALLIANCE],
    ];

    /** @var array<int, ?int> corporation => alliance */
    public array $corps = [self::CORP => self::ALLIANCE, 98000002 => self::ALLIANCE, 98000003 => self::STRANGERS];

    /** @var array<int, array{0: string, 1: string}> webhook name and message */
    public array $sent = [];
    public bool $delivers = true;

    /** @param array<int, array{0: int, 1: int, 2: float, 3?: string, 4?: string}> $transfers member, other side, ISK, type, day */
    private function journal(array $transfers): void
    {
        $rows = [];
        foreach ($transfers as $i => $t) {
            $rows[] = [
                'id' => $i + 1, 'character_id' => $t[0], 'first_party_id' => $t[2] < 0 ? $t[0] : $t[1], 'second_party_id' => $t[2] < 0 ? $t[1] : $t[0],
                'amount' => $t[2], 'ref_type' => $t[3] ?? 'player_donation', 'date' => ($t[4] ?? Carbon::now()->toDateString()) . ' 10:00:00', 'reason' => '', 'description' => '',
            ];
        }
        Rows::table('character_wallet_journals', $rows);
    }

    private function set(array $settings): void
    {
        $rows = [];
        foreach ($settings + ['donation_flags_enabled' => true] as $key => $value) {
            $rows[] = ['key' => $key, 'value' => is_array($value) ? json_encode($value) : (string) $value, 'type' => is_array($value) ? 'json' : (is_bool($value) ? 'boolean' : 'string')];
        }
        Rows::table('hr_manager_settings', $rows);
    }

    private function service(): DonationScanService
    {
        $names = new class($this) extends NameResolutionService {
            public function __construct(private TransferFlagTest $world) {}

            /** ESI refuses the whole list over one id that is no character. */
            public function resolveAffiliations(array $ids): array
            {
                if (max($ids ?: [0]) > 98000000) {
                    return [];
                }

                return array_map(fn ($at) => ['corporation_id' => $at[0], 'alliance_id' => $at[1]], array_intersect_key($this->world->flies, array_flip($ids)));
            }

            public function resolveCorporationAlliances(array $ids): array
            {
                return array_intersect_key($this->world->corps, array_flip($ids));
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
        $standings = new class extends StandingsReferenceService {
            public function __construct() {}

            public function resolvedStandings(): array
            {
                return ['character:2004' => -10];
            }

            public function standingForEntity(string $type, int $id, ?int $corp = null, ?int $alliance = null): ?array
            {
                return $id === 2004 ? ['standing' => -10, 'from' => 'own', 'via_type' => 'character', 'via_id' => 2004] : null;
            }
        };
        Container::bind(NameResolutionService::class, $names);
        Container::bind(AccountCharacterResolver::class, new AccountCharacterResolver());

        return new DonationScanService($standings, $names, new AccountCharacterResolver());
    }

    private function world(): void
    {
        Rows::table('corporation_members', array_map(fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id], [self::MEMBER, self::ALT]));
        Rows::table('refresh_tokens', array_map(fn (int $id) => ['character_id' => $id, 'user_id' => 500, 'deleted_at' => null], [self::MEMBER, self::ALT, self::AWAY]));
        Rows::table('users', [['id' => 500, 'main_character_id' => self::MEMBER]]);
        foreach (['hr_manager_donation_flags', 'hr_manager_donation_scan_state', 'hr_manager_transfer_alerts', 'hr_manager_webhook_configurations'] as $table) {
            Rows::table($table, []);
        }
    }

    /** @return array<int, int> who the flags are about */
    private function flagged(): array
    {
        $ids = array_map('intval', array_column(Rows::all('hr_manager_donation_flags'), 'counterparty_id'));
        sort($ids);

        return $ids;
    }

    private function everybody(): array
    {
        return array_map(fn (int $other) => [self::MEMBER, $other, 600e6], [
            self::ALT, self::AWAY, self::ALLY, self::FRIEND, self::STRANGER, self::RATED, self::CORP, 98000002, 98000003, self::STRANGERS,
        ]);
    }

    public function test_only_who_is_rated_badly_counts_until_told_otherwise(): void
    {
        $this->world();
        $this->journal($this->everybody());
        $this->set([]);
        $this->service()->scan();

        $this->assertSame([self::RATED], $this->flagged());
        $this->assertSame('standing', Rows::all('hr_manager_donation_flags')[0]['flagged_for']);
    }

    public function test_outside_the_alliance_leaves_out_our_own(): void
    {
        $this->world();
        $this->journal($this->everybody());
        $this->set(['donation_flags_scope' => 'outside', 'donation_flags_excluded' => [['id' => self::FRIENDS, 'type' => 'alliance', 'name' => 'Friends']]]);
        $this->service()->scan();

        // Not their own alt with the strangers, nor the friends, the ally, or the corp they pay tax to.
        $this->assertSame([self::STRANGER, self::RATED, 98000003, self::STRANGERS], $this->flagged());
        $why = array_column(Rows::all('hr_manager_donation_flags'), 'flagged_for', 'counterparty_id');
        $this->assertSame(['outside', 'standing'], [$why[self::STRANGER], $why[self::RATED]]);
    }

    public function test_the_exclusion_list_wins_over_a_bad_rating(): void
    {
        $this->world();
        $this->journal([[self::MEMBER, self::RATED, 600e6]]);
        $this->set(['donation_flags_excluded' => [['id' => self::RATED, 'type' => 'character', 'name' => null]]]);
        $this->service()->scan();

        $this->assertSame([], $this->flagged());
    }

    /** @param array<int, array{0:int, 1:string}> $mapped character => [identity, why] */
    private function identities(array $mapped, array $people = [[7, 500, null]]): void
    {
        Rows::table('hr_manager_character_identity_mappings', array_map(fn (int $id) => [
            'character_id' => $id, 'player_identity_id' => $mapped[$id][0], 'reason' => $mapped[$id][1], 'effective_to' => null,
        ], array_keys($mapped)));
        Rows::table('hr_manager_player_identities', array_map(fn (array $p) => [
            'id' => $p[0], 'seat_user_id' => $p[1], 'merged_into_id' => $p[2], 'deleted_at' => null,
        ], $people));
    }

    /** Between the member and their character outside the alliance, both ways. */
    private function flaggedBetweenOwn(): array
    {
        foreach (['hr_manager_donation_flags', 'hr_manager_donation_scan_state'] as $table) {
            Rows::table($table, []);
        }
        $this->journal([[self::MEMBER, self::AWAY, -900e6], [self::ALT, self::AWAY, 900e6, 'player_trading']]);
        $this->set(['donation_flags_scope' => 'outside']);
        $this->service()->scan();

        return $this->flagged();
    }

    public function test_an_own_character_outside_the_alliance_counts_as_own_whatever_hr_wrote_down_about_it(): void
    {
        $this->world();

        // HR's own record is only made once somebody opens the character, so it can know one and not the other.
        foreach ([[self::MEMBER, self::ALT], [self::AWAY], [self::MEMBER, self::ALT, self::AWAY]] as $opened) {
            $this->identities(array_fill_keys($opened, [7, 'auto_seat']));
            $this->assertSame([], $this->flaggedBetweenOwn(), 'known to HR: ' . implode(', ', $opened));
        }

        // Seen before it was linked to the account, or while it was on another one.
        $this->identities([self::MEMBER => [7, 'auto_seat'], self::AWAY => [9, 'ghost_unregistered']], [[7, 500, null], [9, null, null]]);
        $this->assertSame([], $this->flaggedBetweenOwn());
        $this->identities([self::MEMBER => [7, 'auto_seat'], self::AWAY => [9, 'auto_seat']], [[7, 500, null], [9, 600, null]]);
        $this->assertSame([], $this->flaggedBetweenOwn());

        // A key that was taken back still says whose it was.
        Rows::table('refresh_tokens', array_map(fn (array $token) => ['deleted_at' => $token['character_id'] === self::AWAY ? '2026-10-01 00:00:00' : null] + $token, Rows::all('refresh_tokens')));
        $this->assertSame([], $this->flaggedBetweenOwn());
    }

    public function test_what_a_director_said_about_a_character_comes_first(): void
    {
        $this->world();
        Rows::table('refresh_tokens', [
            ['character_id' => self::MEMBER, 'user_id' => 500, 'deleted_at' => null],
            ['character_id' => self::ALT, 'user_id' => 500, 'deleted_at' => null],
            ['character_id' => self::AWAY, 'user_id' => 600, 'deleted_at' => null],
        ]);

        // Two accounts of one person, merged by hand. The second in two steps, and nobody has opened the character since.
        $this->identities([self::MEMBER => [7, 'auto_seat']], [[7, 500, null], [8, null, 7], [9, 600, 8]]);
        $this->assertSame([], $this->flaggedBetweenOwn());

        $this->identities([self::MEMBER => [7, 'auto_seat']], [[7, 500, null], [9, 600, null]]);
        $this->assertSame([self::AWAY, self::AWAY], $this->flaggedBetweenOwn());

        // Sold to somebody else, and its old key is still on the seller's account.
        $this->world();
        $this->identities([self::MEMBER => [7, 'auto_seat'], self::AWAY => [9, 'account_takeover']], [[7, 500, null], [9, 600, null]]);
        $this->assertSame([self::AWAY, self::AWAY], $this->flaggedBetweenOwn());
    }

    public function test_a_corporation_one_of_their_characters_runs_counts_as_own(): void
    {
        $this->world();
        $this->identities([self::MEMBER => [7, 'auto_seat']]);
        $theirs = 98000003;
        $paid   = [[self::MEMBER, $theirs, -900e6], [self::ALT, $theirs, 900e6], [self::MEMBER, 98000005, -900e6]];
        $this->corps[98000005] = self::STRANGERS;
        $ceo = fn (int $character) => Rows::table('corporation_infos', [
            ['corporation_id' => $theirs, 'ceo_id' => $character],
            ['corporation_id' => 98000005, 'ceo_id' => self::STRANGER],
        ]);
        $this->set(['donation_flags_scope' => 'outside']);

        $ceo(self::AWAY);
        $this->journal($paid);
        $this->service()->scan();
        $this->assertSame([98000005], $this->flagged());

        // Just a member there, and somebody else runs it.
        $ceo(self::STRANGER);
        foreach (['hr_manager_donation_flags', 'hr_manager_donation_scan_state'] as $table) {
            Rows::table($table, []);
        }
        $this->service()->scan();
        $this->assertSame([$theirs, $theirs, 98000005], $this->flagged());

        // Flagged before, and it is theirs now: kept, but left out.
        $ceo(self::AWAY);
        $this->assertSame([98000005], array_map(fn ($flag) => (int) $flag->counterparty_id, $this->service()->flagsForCharacters([self::MEMBER, self::ALT])['rows']));
        $this->assertSame(1, array_sum($this->service()->tierCounts()));
        $this->assertCount(3, $this->flagged());
    }

    public function test_a_flag_from_before_hr_knew_it_was_their_own_character_is_kept_but_not_shown_or_sent(): void
    {
        $this->world();
        $everybody = Rows::all('refresh_tokens');
        Rows::table('refresh_tokens', array_values(array_filter($everybody, fn (array $token) => $token['character_id'] !== self::AWAY)));
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, Carbon::now()->subDays(5)->toDateTimeString())]);
        $this->journal([[self::MEMBER, self::AWAY, 900e6], [self::MEMBER, self::STRANGER, 800e6]]);
        $this->set(['donation_flags_scope' => 'outside']);
        $this->service()->scan();

        $shown = fn () => array_map(fn ($flag) => (int) $flag->counterparty_id, $this->service()->flagsForCharacters([self::MEMBER, self::ALT])['rows']);
        $count = fn () => array_sum($this->service()->tierCounts());
        $this->assertEqualsCanonicalizing([self::AWAY, self::STRANGER], $shown());
        $this->assertSame(2, $count());

        // They link it the next day.
        Rows::table('refresh_tokens', $everybody);
        $this->assertSame([self::STRANGER], $shown());
        $this->assertSame(1, $count());
        $this->assertSame(1, $this->service()->flagsForCharacters([self::MEMBER, self::ALT])['total']);
        $this->assertSame(1, $this->announce());
        $this->assertStringNotContainsString('Name ' . self::AWAY, $this->sent[0][1]);
        $this->assertSame([self::AWAY, self::STRANGER], $this->flagged());
    }

    public function test_isk_in_a_trade_window_counts_and_a_market_sale_does_not(): void
    {
        $this->world();
        $this->journal([[self::MEMBER, self::RATED, -600e6, 'player_trading'], [self::MEMBER, self::RATED, 600e6, 'market_transaction']]);
        $this->set([]);
        $this->service()->scan();

        $flags = Rows::all('hr_manager_donation_flags');
        $this->assertCount(1, $flags);
        $this->assertSame(['trade', 'out'], [$flags[0]['kind'], $flags[0]['direction']]);
    }

    public function test_somebody_esi_says_nothing_about_waits_and_is_not_called_an_outsider(): void
    {
        $this->world();
        $this->journal([[self::MEMBER, self::ALLY, 600e6]]);
        $this->set(['donation_flags_scope' => 'outside']);
        $known = $this->flies[self::ALLY];
        unset($this->flies[self::ALLY]);

        $this->service()->scan();
        $this->assertSame([], $this->flagged());
        $this->assertSame([0, 1], [(int) Rows::all('hr_manager_donation_scan_state')[0]['last_journal_id'], (int) Rows::all('hr_manager_donation_scan_state')[0]['halt_count']]);

        // ESI is back, and they turn out to be a stranger after all.
        $this->flies[self::ALLY] = [98000003, self::STRANGERS];
        $this->service()->scan();
        $this->assertSame([self::ALLY], $this->flagged());

        // The same when it is our own alliance nobody can tell.
        $this->flies[self::ALLY] = $known;
        unset($this->corps[self::CORP]);
        Rows::table('hr_manager_donation_flags', []);
        Rows::table('hr_manager_donation_scan_state', []);
        $this->service()->scan();
        $this->assertSame([], Rows::all('hr_manager_donation_scan_state'));
    }

    // ---- Who is told

    private function webhook(int $id, string $since, ?int $corp = null): array
    {
        return ['id' => $id, 'name' => 'hook ' . $id, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => $corp, 'notify_hostile_transfer' => 1, 'hostile_transfer_since' => $since];
    }

    private function announce(): int
    {
        $webhooks = new class($this) extends WebhookService {
            public function __construct(private TransferFlagTest $world) {}

            public function sendDiscordWebhook(WebhookConfiguration $config, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                $this->world->sent[] = [(string) $config->name, (string) $embed['description']];

                return $this->world->delivers;
            }
        };

        return (new TransferAlertService(new NotificationService($webhooks), new AccountCharacterResolver()))->announce();
    }

    private function scanAndAnnounce(): int
    {
        $this->service()->scan();

        return $this->announce();
    }

    public function test_only_transfers_from_after_the_webhook_was_switched_on_are_sent_and_only_once(): void
    {
        $this->world();
        $old = Carbon::now()->subDays(30)->toDateString();
        $new = Carbon::now()->subDay()->toDateString();
        $this->journal([[self::MEMBER, self::RATED, 700e6, 'player_donation', $old], [self::ALT, self::RATED, -800e6, 'player_trading', $new], [self::MEMBER, self::RATED, 600e6, 'player_donation', $new]]);
        $this->set([]);
        Rows::table('hr_manager_webhook_configurations', [
            $this->webhook(1, Carbon::now()->subDays(5)->toDateTimeString()),
            $this->webhook(2, Carbon::now()->toDateTimeString()),
            $this->webhook(3, Carbon::now()->subDays(5)->toDateTimeString(), 98000009),
        ]);

        $this->assertSame(2, $this->scanAndAnnounce());
        $this->assertCount(3, $this->flagged());

        // Both characters are one person, so it is one message.
        $this->assertSame(['hook 1'], array_column($this->sent, 0));
        $message = $this->sent[0][1];
        $this->assertStringContainsString('**Name 1001** has 2 new flagged ISK transfers', $message);
        $this->assertStringContainsString('Sent **800,000,000 ISK** to **Name 2004**', $message);
        $this->assertStringContainsString('in a direct trade, on Name 1002', $message);
        $this->assertStringNotContainsString('700,000,000', $message);

        // Not again the next night, and not when new criteria find them all over again.
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->service()->rebuild();
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->assertCount(3, $this->flagged());
        $this->assertCount(1, $this->sent);
    }

    public function test_a_message_that_did_not_arrive_is_tried_again(): void
    {
        $this->world();
        $this->journal([[self::MEMBER, self::RATED, 600e6]]);
        $this->set([]);
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, Carbon::now()->subDays(5)->toDateTimeString())]);

        $this->delivers = false;
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->delivers = true;
        $this->assertSame(1, $this->scanAndAnnounce());
        $this->assertSame(0, $this->scanAndAnnounce());
    }

    public function test_messages_switched_off_do_not_pile_up(): void
    {
        $this->world();
        $this->journal([[self::MEMBER, self::RATED, 600e6]]);
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, Carbon::now()->subDays(5)->toDateTimeString())]);

        $this->set(['enable_webhooks' => false]);
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->set([]);
        $this->assertSame(0, $this->scanAndAnnounce());
        $this->assertSame([], $this->sent);
    }

    public function test_a_long_list_says_how_many_it_left_out(): void
    {
        $this->world();
        $this->journal(array_fill(0, 13, [self::MEMBER, self::RATED, 600e6]));
        $this->set([]);
        Rows::table('hr_manager_webhook_configurations', [$this->webhook(1, Carbon::now()->subDays(5)->toDateTimeString())]);

        $this->assertSame(13, $this->scanAndAnnounce());
        $this->assertSame(10, substr_count($this->sent[0][1], '•'));
        $this->assertStringContainsString('and 3 more on their page', $this->sent[0][1]);
    }

    // ---- The exclusion list

    public function test_saving_the_list_while_esi_is_down_keeps_who_was_on_it(): void
    {
        $down = new class extends NameResolutionService {
            public function __construct() {}

            public function resolveEntityNames(array $ids): array
            {
                return [];
            }

            public function resolveNamesToEntities(array $names, array $types = []): array
            {
                return [];
            }
        };
        $admin = new StandingsAdminService($down, $this->createStub(StandingsReferenceService::class));
        $known = [['id' => self::FRIENDS, 'type' => 'alliance', 'name' => 'Good Friends']];

        $list = $admin->identify("good friends\n\n98000004\nNobody At All", $known);
        $this->assertSame([98000004, self::FRIENDS], array_column($list['entities'], 'id'));
        $this->assertSame('Good Friends', $list['entities'][1]['name']);
        $this->assertSame(['Nobody At All'], $list['unresolved']);
    }
}
