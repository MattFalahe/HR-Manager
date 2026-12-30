<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\HandlerService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Whoever joins an application first owns it, the others help. */
class HandlerServiceTest extends TestCase
{
    private const ANN = 7;
    private const BOB = 14;
    private const CAT = 21;

    private function joined(int $id, int $application, int $user, string $at): array
    {
        return ['id' => $id, 'application_id' => $application, 'user_id' => $user, 'joined_at' => "2026-12-01 $at"];
    }

    public function test_the_first_to_join_is_the_main_handler(): void
    {
        Rows::table('hr_manager_application_handlers', [
            $this->joined(2, 100, self::BOB, '12:00:00'),
            // Her date moved when her role was changed, her place does not.
            $this->joined(1, 100, self::ANN, '18:00:00'),
            $this->joined(3, 101, self::CAT, '09:00:00'),
            $this->joined(5, 102, self::BOB, '09:00:00'),
            $this->joined(4, 102, self::ANN, '09:00:00'),
        ]);

        $this->assertSame([100 => self::ANN, 101 => self::CAT, 102 => self::ANN], $this->sorted((new HandlerService())->mainHandlers([100, 101, 102, 103])));
        $this->assertSame([], (new HandlerService())->mainHandlers([]));
    }

    public function test_the_next_in_line_takes_over_when_they_leave(): void
    {
        Rows::table('hr_manager_application_handlers', [$this->joined(1, 100, self::BOB, '12:00:00')]);

        $this->assertSame([100 => self::BOB], (new HandlerService())->mainHandlers([100]));
    }

    /** Joining again from a page that was still open must not cost anybody their place. */
    public function test_joining_again_keeps_the_date_they_joined(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Http/Controllers/ApplicationController.php');
        $join = substr($source, (int) strpos($source, 'function joinAsHandler'), 2200);

        $this->assertStringContainsString('ApplicationHandler::firstOrCreate(', $join);
        $this->assertStringNotContainsString('updateOrCreate', $join);
    }

    private function sorted(array $rows): array
    {
        ksort($rows);

        return $rows;
    }
}
