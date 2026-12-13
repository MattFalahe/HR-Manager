<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CrossPluginDataService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Who is behind on their mining tax.
 *
 * One count of Mining Manager's bills, read by the classifier, the profiles and
 * Corp Health. There used to be three, and the same member could be 100% on one
 * page, 0% on the next and an untaxed earner on a third.
 */
class TaxComplianceTest extends TestCase
{
    private const MINER = 1001;

    private const LATE = '2026-10-20';
    private const NOT_DUE = '2026-11-20';

    /** @param array<string, mixed> $over */
    public static function bill(float $owed, float $paid, string $due, array $over = []): array
    {
        return $over + [
            'character_id' => self::MINER,
            'amount_owed'  => $owed,
            'amount_paid'  => $paid,
            'status'       => $paid >= $owed ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            'due_date'     => $due,
            'created_at'   => '2026-10-06 00:00:00',
        ];
    }

    /** What the wallet plugin itself says, which none of these figures come from. */
    private function service(bool $walletHasTax = true): CrossPluginDataService
    {
        return new class ($walletHasTax) extends CrossPluginDataService {
            public function __construct(private bool $walletHasTax) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return true;
            }

            protected function callBridge(string $capabilityName, array $args): array
            {
                return ['available' => true, 'data' => $this->walletHasTax
                    ? ['overall_compliance_pct' => 12.0, 'total_owed' => 999.0, 'total_paid' => 1.0, 'by_period' => []]
                    : null];
            }
        };
    }

    private function read(array $bills): array
    {
        Rows::table('mining_taxes', $bills);

        return $this->service()->getCharacterTaxCompliance(self::MINER, 2000)['data'];
    }

    public function test_paid_and_late_bills_are_judged_and_the_rest_is_shown_apart(): void
    {
        $this->assertSame([
            'total_owed' => 400.0, 'total_paid' => 100.0, 'compliance_pct' => 25.0, 'not_due' => 60.0, 'late_bills' => 1,
        ], $this->read([
            self::bill(100, 100, self::NOT_DUE),
            self::bill(300, 0, self::LATE),
            self::bill(80, 20, self::NOT_DUE),
        ]));
    }

    public function test_having_only_just_been_billed_is_no_figure_at_all(): void
    {
        $tax = $this->read([self::bill(500, 0, self::NOT_DUE)]);

        $this->assertNull($tax['compliance_pct']);
        $this->assertSame(500.0, $tax['not_due']);
    }

    public function test_what_a_director_waived_was_never_owed(): void
    {
        $tax = $this->read([
            self::bill(500, 0, self::LATE, ['status' => 'waived']),
            self::bill(500, 0, self::LATE, ['status' => 'exempted']),
            self::bill(300, 50, self::LATE, ['waived_amount' => 250]),
        ]);

        $this->assertSame(100.0, $tax['compliance_pct']);
        $this->assertSame(0, $tax['late_bills']);
    }

    public function test_paying_one_bill_twice_does_not_cover_another(): void
    {
        $this->assertSame(50.0, $this->read([
            self::bill(100, 200, self::LATE),
            self::bill(100, 0, self::LATE),
        ])['compliance_pct']);
    }

    public function test_bills_older_than_the_window_are_left_alone(): void
    {
        $this->assertNull($this->read([
            self::bill(100, 0, '2026-03-20', ['created_at' => '2026-03-01 00:00:00']),
        ])['compliance_pct']);
    }

    public function test_without_mining_manager_there_is_no_tax_to_speak_of(): void
    {
        $answer = $this->service(false)->getCharacterTaxCompliance(self::MINER, 2000);

        $this->assertSame(['available' => true, 'data' => null], $answer);
    }

    public function test_every_reader_gets_the_same_figure(): void
    {
        $bills = [self::bill(300, 90, self::LATE), self::bill(80, 0, self::NOT_DUE)];
        $profile = $this->read($bills);
        $history = $this->service()->getTaxHistory(self::MINER);
        $corp = $this->service()->getTaxTotals([self::MINER, 1002]);

        $this->assertSame(30.0, $profile['compliance_pct']);
        $this->assertSame(30.0, $history['compliance_pct']);
        $this->assertSame(['owed' => 300.0, 'paid' => 90.0, 'not_due' => 80.0, 'late' => 1], $corp[self::MINER]);
        $this->assertArrayNotHasKey(1002, $corp);
        $this->assertSame(380.0, $history['total_owed']);
    }
}
