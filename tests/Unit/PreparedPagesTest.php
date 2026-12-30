<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\PreparedPagesService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\TestCase;

/**
 * Whether an update of HR shows on pages somebody opened just before it.
 *
 * Laravel keeps a prepared copy of a page until the page's file is newer. A
 * release carries the date it was made, so a copy from between then and the
 * update looks like the newer one and stayed.
 */
class PreparedPagesTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = str_replace('\\', '/', sys_get_temp_dir()) . '/hr-pages-' . bin2hex(random_bytes(4));
        foreach (['views/settings/partials', 'elsewhere', 'prepared'] as $sub) {
            mkdir($this->folder . '/' . $sub, 0777, true);
        }
        foreach (['views/settings/index.blade.php', 'views/settings/partials/_row.blade.php', 'views/notes.txt', 'elsewhere/index.blade.php'] as $file) {
            file_put_contents($this->folder . '/' . $file, 'new');
        }
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->folder);

        parent::tearDown();
    }

    /** Laravel's own naming: a copy is called after the path as the finder spells it. */
    private function copyOf(string $path): string
    {
        return $this->folder . '/prepared/' . md5($path) . '.php';
    }

    private function prepare(string $path): string
    {
        file_put_contents($this->copyOf($path), 'old');

        return $this->copyOf($path);
    }

    private function laravel(array $hints): void
    {
        Container::bind('view', new class($hints) {
            public function __construct(private array $hints) {}
            public function getFinder() { return $this; }
            public function getHints(): array { return $this->hints; }
        });
        Container::bind('blade.compiler', new class(fn (string $path) => $this->copyOf($path)) {
            public function __construct(private \Closure $copyOf) {}
            public function getCompiledPath(string $path): string { return ($this->copyOf)($path); }
        });
    }

    public function test_every_copy_of_a_page_of_hr_goes(): void
    {
        // HR hands its folder over with a slash at the end, and Laravel adds
        // one of its own, so the path has two.
        $page = $this->prepare($this->folder . '/views//settings/index.blade.php');
        $part = $this->prepare($this->folder . '/views//settings/partials/_row.blade.php');
        $this->laravel(['hr-manager' => [$this->folder . '/views/']]);

        $this->assertSame(2, (new PreparedPagesService())->forget());
        $this->assertFileDoesNotExist($page);
        $this->assertFileDoesNotExist($part);
        $this->assertSame(0, (new PreparedPagesService())->forget(), 'nothing left to drop the second time');
    }

    public function test_the_pages_of_seat_and_other_plugins_are_left_alone(): void
    {
        $other = $this->prepare($this->folder . '/elsewhere/index.blade.php');
        $this->laravel(['hr-manager' => [$this->folder . '/views/'], 'mining-manager' => [$this->folder . '/elsewhere']]);

        $this->assertSame(0, (new PreparedPagesService())->forget());
        $this->assertFileExists($other);
    }

    public function test_recruitment_pages_an_operator_changed_are_covered_too(): void
    {
        $own = $this->prepare($this->folder . '/elsewhere/index.blade.php');
        $this->laravel(['hr-manager' => [$this->folder . '/elsewhere', $this->folder . '/views/', $this->folder . '/gone']]);

        $this->assertSame(1, (new PreparedPagesService())->forget());
        $this->assertFileDoesNotExist($own);
    }

    public function test_an_update_goes_on_when_laravel_has_no_pages_to_offer(): void
    {
        $this->assertSame(0, (new PreparedPagesService())->forget());
    }
}
