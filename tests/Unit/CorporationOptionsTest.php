<?php

namespace HrManager\Tests\Unit;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Services\MembershipChangeService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** The dropdowns to pick a corporation from. SeAT knows hundreds, HR looks after a few. */
class CorporationOptionsTest extends TestCase
{
    private const OURS = 98000002;
    private const ALSO_OURS = 98000004;

    protected function setUp(): void
    {
        parent::setUp();
        Rows::table('corporation_infos', [
            ['corporation_id' => 98000001, 'name' => 'Aardvark', 'ticker' => 'AARD'],
            ['corporation_id' => self::OURS, 'name' => 'Middle', 'ticker' => 'MIDL'],
            ['corporation_id' => 98000003, 'name' => 'Nobody', 'ticker' => 'NOB'],
            ['corporation_id' => self::ALSO_OURS, 'name' => 'Zebra', 'ticker' => 'ZEBRA'],
        ]);
        Container::bind(MembershipChangeService::class, new class([self::OURS, self::ALSO_OURS]) extends MembershipChangeService {
            public function __construct(private array $ids)
            {
            }

            public function monitoredCorporations(): array
            {
                return $this->ids;
            }
        });
    }

    /** @return array<int, bool> whether HR looks after it, by corporation id */
    private function offered(?array $allowed): array
    {
        $page = new class {
            use ScopesCorporationAccess;

            public function options(?array $allowed)
            {
                return $this->corporationOptions($allowed);
            }
        };

        return $page->options($allowed)->mapWithKeys(fn ($corp) => [(int) $corp->corporation_id => $corp->looked_after])->all();
    }

    public function test_an_admin_still_gets_every_corporation_and_ours_are_marked(): void
    {
        $this->assertSame([98000001 => false, self::OURS => true, 98000003 => false, self::ALSO_OURS => true], $this->offered(null));
    }

    public function test_anybody_else_gets_only_the_ones_they_may_see(): void
    {
        $this->assertSame([98000001 => false, self::OURS => true], $this->offered([98000001, self::OURS]));
        $this->assertSame([], $this->offered([]));
    }
}
