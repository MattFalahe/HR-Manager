<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\DatabaseMemoryService;
use HrManager\Tests\TestCase;

/**
 * How much memory Help tells somebody to give their database.
 *
 * Too little is only slow. Too much, and Linux stops the database when the
 * server runs out, so the advice must never go past what the server can spare.
 */
class DatabaseMemoryTest extends TestCase
{
    private const GB = DatabaseMemoryService::GB;

    private const MB = DatabaseMemoryService::MB;

    private function server(int $set, int $data, ?int $ram): DatabaseMemoryService
    {
        return new class($set, $data, $ram) extends DatabaseMemoryService {
            public function __construct(private int $set, private int $data, private ?int $ram)
            {
            }

            protected function memorySet(): int
            {
                return $this->set;
            }

            protected function dataSize(): int
            {
                return $this->data;
            }

            protected function serverRam(): ?int
            {
                return $this->ram;
            }
        };
    }

    public function test_a_server_gives_a_quarter_of_its_ram(): void
    {
        foreach ([2 => '256M', 4 => '1G', 6 => '1G', 8 => '2G', 16 => '4G', 32 => '8G', 64 => '16G'] as $gb => $setting) {
            $this->assertSame($setting, DatabaseMemoryService::setting(DatabaseMemoryService::share($gb * self::GB)), "{$gb} GB");
            // Linux always reports a little less than what was bought.
            $this->assertSame($setting, DatabaseMemoryService::setting(DatabaseMemoryService::share((int) ($gb * 0.955 * self::GB))), "{$gb} GB as Linux counts it");
        }
    }

    public function test_no_suggestion_takes_more_than_the_server_can_spare(): void
    {
        for ($ram = 1; $ram <= 256; $ram++) {
            $given = DatabaseMemoryService::suggest(500 * self::GB, $ram * self::GB);
            $this->assertLessThanOrEqual($ram * self::GB * 0.27, $given, "{$ram} GB");
        }
    }

    public function test_a_small_seat_on_a_big_server_is_not_told_to_take_a_quarter(): void
    {
        $this->assertSame('3G', DatabaseMemoryService::setting(DatabaseMemoryService::suggest((int) (1.2 * self::GB), 64 * self::GB)));
        $this->assertSame('640M', DatabaseMemoryService::setting(DatabaseMemoryService::suggest(300 * self::MB, 64 * self::GB)));
        $this->assertSame('128M', DatabaseMemoryService::setting(DatabaseMemoryService::suggest(10 * self::MB, 64 * self::GB)));
    }

    public function test_the_default_is_not_enough_for_years_of_data(): void
    {
        $r = $this->server(128 * self::MB, (int) (4.18 * self::GB), 32755796 * 1024)->read();

        $this->assertFalse($r['enough']);
        $this->assertSame('8G', DatabaseMemoryService::setting($r['suggested']));
        $this->assertSame('4.2 GB', DatabaseMemoryService::size($r['data']));
        $this->assertSame('128 MB', DatabaseMemoryService::size($r['set']));
    }

    public function test_what_suits_the_server_counts_as_enough(): void
    {
        $data = (int) (4.18 * self::GB);

        $this->assertTrue($this->server(8 * self::GB, $data, 32 * self::GB)->read()['enough']);
        $this->assertTrue($this->server(5 * self::GB, $data, 32 * self::GB)->read()['enough'], 'all of the data fits');
        $this->assertTrue($this->server(2 * self::GB, $data, 8 * self::GB)->read()['enough'], 'the server has no more to give');
        $this->assertTrue($this->server(128 * self::MB, 90 * self::MB, 4 * self::GB)->read()['enough'], 'a new SeAT needs nothing');
    }

    public function test_the_lines_to_copy_never_turn_down_what_is_set(): void
    {
        $roomy = $this->server(8 * self::GB, (int) (1.2 * self::GB), 62 * self::GB)->read();
        $this->assertSame(['3G', '8G'], [DatabaseMemoryService::setting($roomy['suggested']), $roomy['setting']]);

        $this->assertSame('8G', $this->server(128 * self::MB, (int) (4.18 * self::GB), 32 * self::GB)->read()['setting']);
    }

    public function test_a_database_elsewhere_goes_by_its_data(): void
    {
        $r = $this->server(128 * self::MB, 3 * self::GB, null)->read();

        $this->assertNull($r['ram']);
        $this->assertSame('6G', DatabaseMemoryService::setting($r['suggested']));
    }

    public function test_a_database_that_does_not_say_gives_no_advice(): void
    {
        $this->assertNull($this->server(0, 3 * self::GB, null)->read());
        $this->assertNull($this->server(128 * self::MB, 0, null)->read());
    }

    public function test_the_ram_is_read_the_way_linux_writes_it(): void
    {
        $this->assertSame(32755796 * 1024, DatabaseMemoryService::ramIn("MemTotal:       32755796 kB\nMemFree:        19372136 kB\n"));
        $this->assertNull(DatabaseMemoryService::ramIn(''));
    }
}
