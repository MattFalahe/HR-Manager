<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\HistoryEventService;
use HrManager\Services\WalletEventHandler;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\TestCase;

/**
 * Corp Wallet Manager's two rarer events, shaped as it sends them. HR read
 * them by names that were never in there, which no error ever said.
 */
class WalletEventTest extends TestCase
{
    private const CORP = 2000;

    /** @var object{kept: array<int, array{0: string, 1: array, 2: array}>} */
    private object $history;

    private function handler(): WalletEventHandler
    {
        $this->history = new class extends HistoryEventService {
            public array $kept = [];

            public function __construct() {}

            public function record(string $eventType, array $payload, array $context = []): ?\HrManager\Models\MemberHistoryEvent
            {
                $this->kept[] = [$eventType, $payload, $context];

                return null;
            }
        };
        Container::bind(HistoryEventService::class, $this->history);

        return (new \ReflectionClass(WalletEventHandler::class))->newInstanceWithoutConstructor();
    }

    private static function payment(int $transaction, array $with = []): array
    {
        return $with + [
            'transaction_id' => $transaction, 'corporation_id' => self::CORP, 'recipient_id' => 95,
            'recipient_name' => 'Somebody Else', 'recipient_type' => 'character', 'amount' => -750000000.0,
            'division' => 3, 'date' => '2026-12-20 18:30:00', 'description' => 'Cash withdrawal', 'role_id' => null,
        ];
    }

    public function testEveryUnusualPaymentIsKeptAndNotOnlyACorporationsFirst(): void
    {
        $handler = $this->handler();
        $handler->handleUnusualRecipient(self::payment(1));
        $handler->handleUnusualRecipient(self::payment(2));
        $handler->handleUnusualRecipient(self::payment(1));

        $keys = array_column(array_column($this->history->kept, 2), 'idempotency_key');
        $this->assertCount(2, array_unique($keys));
        $this->assertSame($keys[0], $keys[2], 'the same payment twice is one entry');
    }

    public function testAnUnusualPaymentSaysWhatWhereAndWhen(): void
    {
        $this->handler()->handleUnusualRecipient(self::payment(1));
        [$type, $payload, $context] = $this->history->kept[0];

        $this->assertSame('wallet_unusual_recipient', $type);
        $this->assertSame('Unusual recipient: Somebody Else (750,000,000 ISK from wallet division 3).', $payload['reason']);
        $this->assertSame('2026-12-20 18:30:00', $context['occurred_at']);
    }

    public function testAContributionDropSaysHowFar(): void
    {
        $this->handler()->handleContributionDropDetected([
            'corporation_id' => self::CORP, 'character_id' => 1001, 'character_name' => 'Pilot',
            'prior_3mo_avg' => 400000000.0, 'recent_3mo_avg' => 100000000.0, 'drop_ratio' => 0.25,
            'detected_at' => '2026-12-20T18:30:00+00:00', 'role_id' => null,
        ]);

        $this->assertSame(
            'Contribution drop detected: recent avg 100,000,000 vs prior 400,000,000 (75% drop).',
            $this->history->kept[0][1]['reason']
        );
    }
}
