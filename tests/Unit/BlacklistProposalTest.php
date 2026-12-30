<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\BlacklistProposal;
use HrManager\Models\WatchlistEntry;
use HrManager\Services\AccountCharacterResolver;
use HrManager\Services\BlacklistProposalService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\WatchlistService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Recruiters proposing somebody for the blacklist, and somebody else deciding it. */
class BlacklistProposalTest extends TestCase
{
    private const CORP = 98000001;
    private const ELSEWHERE = 98000009;
    private const RECRUITER = 1;
    private const COLLEAGUE = 2;
    private const DECIDES = 3;

    private const NAMES = [10 => 'Rita Recruiter', 30 => 'Dee Decides', 501 => 'Bad Pilot', 502 => 'Bad Alt', 503 => 'Hidden Alt', 601 => 'Scammer One'];

    private \ArrayObject $sent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sent = new \ArrayObject();
        Rows::table('hr_manager_blacklist_proposals', []);
        Rows::table('hr_manager_watchlist_entries', []);
        Rows::table('users', [
            ['id' => self::RECRUITER, 'main_character_id' => 10],
            ['id' => self::COLLEAGUE, 'main_character_id' => 20],
            ['id' => self::DECIDES, 'main_character_id' => 30],
        ]);
        Rows::table('corporation_infos', [['corporation_id' => self::CORP, 'alliance_id' => null]]);
        Rows::table('hr_manager_webhook_configurations', [
            ['id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_blacklist_proposed' => 1],
        ]);

        $webhooks = new class($this->sent) extends WebhookService {
            public function __construct(private \ArrayObject $sent)
            {
            }

            public function sendDiscordWebhook($webhook, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                $this->sent[] = $embed + ['quiet' => $suppressRole];

                return true;
            }
        };
        Container::bind(WebhookService::class, $webhooks);
        Container::bind(NotificationService::class, new NotificationService($webhooks));
        Container::bind(NameResolutionService::class, new class(self::NAMES) extends NameResolutionService {
            public function __construct(private array $known)
            {
            }

            public function getCharacterNames(array $ids): array
            {
                return array_intersect_key($this->known, array_flip($ids));
            }

            public function resolveNamesToEntities(array $names, array $types = []): array
            {
                return [];
            }

            public function resolveAffiliations(array $ids): array
            {
                return [];
            }

            public function resolveCorporationAlliances(array $ids): array
            {
                return [];
            }
        });
        Container::bind(WatchlistService::class, new class(self::NAMES) extends WatchlistService {
            public function __construct(private array $known)
            {
            }

            public function resolveCharacter(string $input): array
            {
                $id = ctype_digit($input) ? (int) $input : array_search(mb_strtolower($input), array_map('mb_strtolower', $this->known), true);

                return isset($this->known[$id])
                    ? ['resolved' => true, 'character_id' => $id, 'character_name' => $this->known[$id]]
                    : ['resolved' => false, 'character_id' => null, 'character_name' => null];
            }

            public function addEntry(string $listType, int $addedByUserId, string $input, ?int $scopeCorporationId = null, ?string $reason = null, string $severity = 'medium', ?\DateTimeInterface $expiresAt = null): array
            {
                return ['success' => true, 'entry' => WatchlistEntry::create([
                    'list_type' => $listType, 'character_id' => (int) $input, 'scope_corporation_id' => $scopeCorporationId,
                    'reason' => $reason, 'severity' => $severity, 'added_by' => $addedByUserId, 'status' => 'active',
                ])];
            }
        });
        // Bad Pilot's account holds one character the recruiter does not know about.
        Container::bind(AccountCharacterResolver::class, new class() extends AccountCharacterResolver {
            public function __construct()
            {
            }

            public function accountKeysFor(array $characterIds): array
            {
                return array_combine($characterIds, array_map(fn ($id) => in_array($id, [501, 502], true) ? 'user:5' : 'char:' . $id, $characterIds));
            }

            public function siblingsFor(int $characterId): array
            {
                return [['character_id' => 501, 'name' => 'Bad Pilot'], ['character_id' => 502, 'name' => 'Bad Alt'], ['character_id' => 503, 'name' => 'Hidden Alt']];
            }
        });
    }

    private function holding(string ...$permissions): object
    {
        return new class($permissions) {
            public int $id = 0;

            public function __construct(private array $permissions)
            {
            }

            public function can(string $permission): bool
            {
                return in_array(substr($permission, strlen('hr-manager.')), $this->permissions, true);
            }
        };
    }

    private function propose(array $in = [], int $user = self::RECRUITER): array
    {
        return (new BlacklistProposalService())->propose($user, $in + [
            'one_player' => true, 'main' => 'Bad Pilot', 'others' => 'Bad Alt', 'corporation_id' => self::CORP,
            'severity' => 'high', 'reason' => 'Awoxed a Rorqual.',
        ], [self::CORP]);
    }

    private function approve(BlacklistProposal $proposal, array $in = [], int $user = self::DECIDES): ?string
    {
        return (new BlacklistProposalService())->approve($proposal, $user, $in + [
            'characters' => ['501', '502'], 'corporation_id' => self::CORP, 'severity' => 'medium',
            'reason' => 'Awoxed a Rorqual. Killmail 1234.', 'answer' => '', 'expires_at' => null,
        ]);
    }

    private function blacklisted(): array
    {
        return array_column(Rows::all('hr_manager_watchlist_entries'), 'character_id');
    }

    public function test_who_may_propose_and_who_decides(): void
    {
        $this->assertTrue(BlacklistProposalService::mayPropose($this->holding('recruiter')));
        $this->assertFalse(BlacklistProposalService::mayPropose($this->holding('recruiter', 'director')), 'a director adds them directly');
        $this->assertFalse(BlacklistProposalService::mayPropose($this->holding('view', 'member', 'personnel')));
        $this->assertFalse(BlacklistProposalService::mayPropose(null));

        $this->assertTrue(BlacklistProposalService::mayDecide($this->holding('blacklist')));
        $this->assertTrue(BlacklistProposalService::mayDecide($this->holding('admin')));
        $this->assertFalse(BlacklistProposalService::mayDecide($this->holding('recruiter', 'personnel', 'director')), 'no tier brings it');
        $this->assertFalse(BlacklistProposalService::mayDecide(null));
    }

    public function test_a_proposal_puts_nobody_on_the_blacklist(): void
    {
        $sent = $this->propose();
        $this->assertNull($sent['problem']);
        $this->assertSame([501 => 'Bad Pilot', 502 => 'Bad Alt'], $sent['proposal']->proposed());
        $this->assertSame(501, $sent['proposal']->mainId());
        $this->assertSame([], $this->blacklisted());

        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString('Rita Recruiter', $this->sent[0]['description']);
        $this->assertStringContainsString('Bad Alt', $this->sent[0]['description']);
        $this->assertStringNotContainsString('Rorqual', json_encode($this->sent[0]), 'the reason stays on the page');
        $this->assertFalse($this->sent[0]['quiet']);
    }

    public function test_what_is_refused(): void
    {
        foreach ([
            'need_reason'         => ['reason' => "  \n "],
            'too_long'            => ['reason' => str_repeat('x', 2001)],
            'need_main'           => ['main' => ''],
            'need_characters'     => ['one_player' => false, 'others' => "\n \n"],
            'too_many_characters' => ['one_player' => false, 'others' => implode("\n", range(1, 51))],
            'unknown'             => ['others' => "Bad Alt\nNobody Hasthis"],
        ] as $problem => $in) {
            $this->assertSame($problem, $this->propose($in)['problem']);
        }
        $this->assertSame('Nobody Hasthis', $this->propose(['others' => "Bad Alt\nNobody Hasthis"])['names']);
        $this->assertSame([], Rows::all('hr_manager_blacklist_proposals'));
        $this->assertCount(0, $this->sent);
    }

    public function test_somebody_already_proposed_or_listed_is_left_out_and_named(): void
    {
        $this->propose();
        $again = $this->propose([], self::COLLEAGUE);
        $this->assertSame(['nothing_new', 'Bad Pilot, Bad Alt'], [$again['problem'], $again['names']]);

        $more = $this->propose(['others' => "Bad Alt\nScammer One"], self::COLLEAGUE);
        $this->assertSame([501 => 'Bad Pilot', 601 => 'Scammer One'], $more['proposal']->proposed(), 'the main stays, so it is clear whose alt it is');
        $this->assertSame([502 => 'Bad Alt'], $more['skipped']);
    }

    public function test_an_entry_for_another_corporation_does_not_count(): void
    {
        Rows::table('hr_manager_watchlist_entries', [
            ['id' => 1, 'list_type' => 'blacklist', 'character_id' => 601, 'scope_corporation_id' => self::ELSEWHERE, 'status' => 'active'],
        ]);
        $this->assertNull($this->propose(['one_player' => false, 'others' => 'Scammer One'])['problem']);
    }

    public function test_nobody_decides_their_own(): void
    {
        $proposal = $this->propose()['proposal'];
        $this->assertSame('own', $this->approve($proposal, [], self::RECRUITER));
        $this->assertSame('own', (new BlacklistProposalService())->decline($proposal, self::RECRUITER, 'no'));
        $this->assertSame([], $this->blacklisted());
    }

    public function test_only_what_was_ticked_goes_on_and_only_what_was_on_the_page(): void
    {
        $proposal = $this->propose()['proposal'];
        $this->assertSame('need_one', $this->approve($proposal, ['characters' => ['601']]), 'a character nobody proposed');
        $this->assertNull($this->approve($proposal, ['characters' => ['501', '503', '601']]));

        $this->assertSame([501, 503], $this->blacklisted());
        $entry = Rows::all('hr_manager_watchlist_entries')[0];
        $this->assertSame(['medium', self::DECIDES, 'Awoxed a Rorqual. Killmail 1234.'], [$entry['severity'], $entry['added_by'], $entry['reason']]);

        $done = BlacklistProposal::where('id', $proposal->id)->first();
        $this->assertSame(BlacklistProposal::STATUS_APPROVED, $done->status);
        $this->assertSame([501 => 'Bad Pilot', 502 => 'Bad Alt'], $done->proposed(), 'still what the recruiter asked for');
        $this->assertSame([501 => 'Bad Pilot', 503 => 'Hidden Alt'], $done->listed());
        $this->assertSame(1, (new BlacklistProposalService())->unread(self::RECRUITER));
        $this->assertTrue($this->sent[1]['quiet'], 'only a new one is worth a ping');
        $this->assertSame('already_decided', $this->approve($proposal));
        $this->assertCount(2, $this->sent);
    }

    public function test_declining_needs_a_reason_and_can_be_done_once(): void
    {
        $service = new BlacklistProposalService();
        $proposal = $this->propose()['proposal'];
        $this->assertSame('need_answer', $service->decline($proposal, self::DECIDES, ' '));
        $this->assertNull($service->decline($proposal, self::DECIDES, 'No proof.'));
        $this->assertSame('already_decided', $service->decline($proposal, self::DECIDES, 'No proof.'));
        $this->assertSame('already_decided', $service->withdraw($proposal));
        $this->assertSame([], $this->blacklisted());
        $this->assertCount(2, $this->sent);
        $this->assertStringNotContainsString('No proof', json_encode($this->sent[1]));
        $this->assertNull($this->propose()['problem'], 'it can be proposed again');
    }

    public function test_an_application_hears_of_one_that_waits(): void
    {
        $service = new BlacklistProposalService();
        $proposal = $this->propose()['proposal'];
        $this->assertSame([502 => 'Bad Alt'], $service->pendingFor([502, 999], self::CORP)['names']);
        $this->assertNull($service->pendingFor([502], self::ELSEWHERE));
        $this->assertNull($service->pendingFor([601], self::CORP));

        $service->withdraw($proposal);
        $this->assertNull($service->pendingFor([502], self::CORP));
    }

    public function test_who_reads_which_proposals(): void
    {
        $service = new BlacklistProposalService();
        $this->propose();
        $reads = function (string $permission, int $userId, ?array $corporations) use ($service) {
            $user = $this->holding($permission);
            $user->id = $userId;

            return $service->readableBy($user, $corporations)->count();
        };
        $this->assertSame(1, $reads('recruiter', self::RECRUITER, [self::CORP]));
        $this->assertSame(0, $reads('recruiter', self::COLLEAGUE, [self::CORP]));
        $this->assertSame(1, $reads('blacklist', self::DECIDES, [self::CORP]));
        $this->assertSame(0, $reads('blacklist', self::DECIDES, [self::ELSEWHERE]));
        $this->assertSame(1, $reads('blacklist', self::DECIDES, null), 'an admin, who has made none');
    }

    public function test_who_has_something_to_decide(): void
    {
        $service = new BlacklistProposalService();
        $this->propose();
        $decides = $this->holding('blacklist');
        $decides->id = self::DECIDES;
        $this->assertSame(1, $service->toDecide($decides, [self::CORP]));
        $this->assertSame(1, $service->toDecide($decides, null));
        $this->assertSame(0, $service->toDecide($decides, [self::ELSEWHERE]));
        $this->assertSame(0, $service->toDecide($this->holding('director'), null));
    }
}
