<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\CorpStatusService;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\NameResolutionService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * The wallet cards on Corp Health, which are about the people in the corp now.
 *
 * The wallet answers for everybody it ever named, so people who had left and
 * corporations it had paid were listed as members to look into, while a miner
 * who never paid anything has no wallet row and was not listed at all.
 */
class CorpWalletCardsTest extends TestCase
{
    private const CORP = 98000001;
    private const PAID_CORP = 98000077;

    private const MAIN = 1001;
    private const ALT = 1002;
    private const MINER = 1003;
    private const LEFT = 1004;
    private const GIVER = 1005;

    private const LATE = '2026-10-20';

    /** @param array<int, array<int, float>> $wallet id => [ever paid in, net over six months, ratting tax] */
    private function corp(array $wallet, array $bills = [], array $mined = [], array $alliance = []): CorpStatusService
    {
        Rows::table('corporation_members', array_map(
            fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id],
            [self::MAIN, self::ALT, self::MINER, self::GIVER, self::LEFT]
        ));
        Rows::table('refresh_tokens', [
            ['character_id' => self::MAIN, 'user_id' => 500, 'deleted_at' => null],
            ['character_id' => self::ALT, 'user_id' => 500, 'deleted_at' => null],
        ]);
        Rows::table('users', [['id' => 500, 'main_character_id' => self::MAIN]]);
        Rows::table('mining_taxes', array_map(
            fn (array $bill) => TaxComplianceTest::bill($bill[1], $bill[2], self::LATE, ['character_id' => $bill[0]]),
            $bills
        ));
        Rows::table('mining_ledger', array_map(
            fn (int $id, float $value) => ['character_id' => $id, 'date' => '2026-10-14', 'total_value' => $value, 'deleted_at' => null],
            array_keys($mined),
            $mined
        ));

        // Still on SeAT's member list, which lags, and recorded by HR as gone.
        Container::bind(CorpPresenceService::class, new class ([self::LEFT]) extends CorpPresenceService {
            public function __construct(private array $left) {}

            public function departedIds(int $corporationId, ?array $among = null): array
            {
                return $this->left;
            }
        });
        Container::bind(NameResolutionService::class, new class extends NameResolutionService {
            public function __construct() {}

            public function getCharacterNamesWithFallback(array $characterIds): array
            {
                return array_combine($characterIds, array_map(fn ($id) => 'Pilot ' . $id, $characterIds));
            }
        });
        Container::bind(CrossPluginDataService::class, new class ($wallet) extends CrossPluginDataService {
            public function __construct(private array $wallet) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return true;
            }

            protected function callBridge(string $capabilityName, array $args): array
            {
                $members = [];
                foreach ($this->wallet as $id => [$ever, $net, $ratting]) {
                    $members[] = [
                        'character_id' => $id, 'lifetime_contribution' => $ever,
                        // All time these look healthy. Only the six months say otherwise.
                        'net_position' => $args[1] === 6 ? $net : $ever,
                        'ratting_income' => $args[1] === 6 ? $ratting : $ever,
                        'active_months' => 3, 'tax_compliance_pct' => 100.0,
                    ];
                }

                return ['available' => true, 'data' => ['available' => true, 'members' => $members]];
            }
        });

        return new class ($alliance) extends CorpStatusService {
            public function __construct(private array $listed) {}

            public function allianceTaxExemptChars(): array
            {
                return array_fill_keys($this->listed, true);
            }
        };
    }

    /** @return array<int, array<string, mixed>> the card's rows by character */
    private function card(CorpStatusService $corp, string $card): array
    {
        $at = new \ReflectionMethod(CorpStatusService::class, $card);
        $at->setAccessible(true);

        return array_column($at->invoke($corp, self::CORP)['list'], null, 'character_id');
    }

    public function test_only_the_people_in_the_corp_are_on_the_cards(): void
    {
        $corp = $this->corp([
            self::LEFT => [0, -50e6, 0], self::PAID_CORP => [0, -34e9, 0], self::CORP => [0, -2e9, 0],
            self::ALT => [0, -50e6, 0],
        ]);

        $this->assertSame([self::MAIN], array_keys($this->card($corp, 'walletAnomalies')));
        $this->assertSame([self::MAIN], array_keys($this->card($corp, 'walletFreeloaders')));
    }

    public function test_a_miner_who_never_paid_the_corp_anything_is_found(): void
    {
        $corp = $this->corp([self::GIVER => [5e9, 1e9, 0]], [[self::MINER, 80e6, 0]], [self::MINER => 800e6]);

        $untaxed = $this->card($corp, 'untaxedEarners');
        $this->assertSame([self::MINER], array_keys($untaxed));
        $this->assertSame(800e6, $untaxed[self::MINER]['earned']);
        $this->assertSame(['VTX'], $this->card($corp, 'walletAnomalies')[self::MINER]['flags']);
        $this->assertTrue($this->card($corp, 'walletFreeloaders')[self::MINER]['active_but_not_paying']);
    }

    /** @param array<int, array{0: int, 1: string, 2: float}> $ticks character, day, what the pilot was paid */
    private function ratted(array $ticks, array $joined = []): void
    {
        Rows::table('character_wallet_journals', array_map(
            fn (array $tick) => ['character_id' => $tick[0], 'ref_type' => 'bounty_prizes', 'date' => $tick[1] . ' 12:00:00', 'amount' => $tick[2]],
            $ticks
        ));
        Rows::table('corporation_member_trackings', array_map(
            fn (int $id, string $day) => ['corporation_id' => self::CORP, 'character_id' => $id, 'start_date' => $day . ' 00:00:00'],
            array_keys($joined),
            $joined
        ));
    }

    public function test_a_ratter_earned_what_ratting_paid_them_not_the_corps_cut_of_it(): void
    {
        $this->ratted([[self::MINER, '2026-10-10', 540e6]]);
        $corp = $this->corp([self::MINER => [60e6, 60e6, 60e6]], [[self::MINER, 5e6, 0]], [self::MINER => 20e6]);

        // 80M by the cut, which left them off the card.
        $this->assertSame(560e6, $this->card($corp, 'untaxedEarners')[self::MINER]['earned']);
    }

    public function test_ratting_done_before_joining_is_not_income_in_this_corp(): void
    {
        $this->ratted(
            [[self::MINER, '2026-08-10', 900e6], [self::MINER, '2026-10-10', 90e6], [self::GIVER, '2026-08-10', 900e6]],
            [self::MINER => '2026-09-15', self::GIVER => '2024-01-01']
        );
        $corp = $this->corp(
            [self::MINER => [10e6, 10e6, 10e6], self::GIVER => [100e6, 100e6, 100e6]],
            [[self::MINER, 5e6, 0], [self::GIVER, 5e6, 0]],
            [self::MINER => 15e6]
        );

        $earned = array_column($this->card($corp, 'untaxedEarners'), 'earned', 'character_id');
        $this->assertSame([self::GIVER => 900e6, self::MINER => 105e6], $earned);
    }

    public function test_the_cut_is_the_least_a_ratter_with_no_readable_wallet_made(): void
    {
        $corp = $this->corp([self::MINER => [130e6, 130e6, 130e6]], [[self::MINER, 5e6, 0]]);

        $this->assertSame(130e6, $this->card($corp, 'untaxedEarners')[self::MINER]['earned']);
    }

    public function test_a_ratter_in_a_corp_that_takes_nothing_is_not_called_a_freeloader(): void
    {
        $this->ratted([[self::GIVER, '2026-10-10', 5e9]]);
        $corp = $this->corp([self::GIVER => [0, 0, 0]]);

        $this->assertFalse($this->card($corp, 'walletFreeloaders')[self::GIVER]['active_but_not_paying']);
    }

    public function test_an_account_owes_and_pays_as_one(): void
    {
        // The alt mines and pays nothing, the main rats. Weighed by ratting the
        // alt's unpaid bills used to disappear.
        $corp = $this->corp(
            [self::MAIN => [2e9, 1e9, 500e6], self::ALT => [1e6, 1e6, 0]],
            [[self::MAIN, 10e6, 10e6], [self::ALT, 90e6, 0]]
        );

        $this->assertSame(10.0, $this->card($corp, 'walletAnomalies')[self::MAIN]['compliance_pct']);
    }

    public function test_an_alt_on_the_alliance_list_lets_the_account_off_every_card(): void
    {
        $owing = [[self::MAIN, 90e6, 0]];
        $wallet = [self::MAIN => [2e9, 1e9, 500e6]];

        $this->assertSame([self::MAIN], array_keys($this->card($this->corp($wallet, $owing), 'untaxedEarners')));

        $listed = $this->corp($wallet + [self::ALT => [1, 1, 0]], $owing, [], [self::ALT]);
        $this->assertSame([], $this->card($listed, 'untaxedEarners'));
        $this->assertSame([], $this->card($listed, 'walletAnomalies'));
    }

    public function test_taking_more_than_giving_goes_by_the_last_six_months(): void
    {
        $corp = $this->corp([self::MINER => [200e6, -300e6, 0], self::GIVER => [3e9, -2e9, 0]]);

        // The giver has paid in enough over the years not to be a taker.
        $this->assertSame([self::MINER], array_keys($this->card($corp, 'walletAnomalies')));
        $this->assertSame(['NEG'], $this->card($corp, 'walletAnomalies')[self::MINER]['flags']);
    }

    public function test_whoever_took_or_owes_the_most_comes_first(): void
    {
        $corp = $this->corp(
            [self::MAIN => [5e6, 5e6, 0], self::GIVER => [9e6, 9e6, 0], self::ALT => [0, 0, 0], self::MINER => [0, -300e6, 0]],
            [[self::MAIN, 1e6, 0], [self::GIVER, 90e6, 0]],
            [self::MAIN => 200e6, self::GIVER => 900e6]
        );

        $this->assertSame([self::MINER, self::GIVER, self::MAIN], array_keys($this->card($corp, 'walletAnomalies')));
        $this->assertSame([self::GIVER, self::MAIN], array_keys($this->card($corp, 'untaxedEarners')));
    }

    public function test_the_count_is_everybody_flagged_not_only_the_ones_listed(): void
    {
        $ids = range(2001, 2020);
        $corp = $this->corp([2001 => [1, 1, 0]], array_map(fn ($id) => [$id, 50e6, 0], $ids), array_fill_keys($ids, 500e6));
        Rows::table('corporation_members', array_map(fn ($id) => ['corporation_id' => self::CORP, 'character_id' => $id], $ids));

        foreach (['walletAnomalies', 'untaxedEarners'] as $card) {
            $at = new \ReflectionMethod(CorpStatusService::class, $card);
            $at->setAccessible(true);
            $out = $at->invoke($corp, self::CORP);

            $this->assertSame([15, 20], [count($out['list']), $out['total']], $card);
        }
    }
}
