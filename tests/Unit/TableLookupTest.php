<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\SchemaMemoService;
use HrManager\Support\Schema;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\Fake\Schema as Database;
use HrManager\Tests\TestCase;

/**
 * Whether a table is there, asked once for a whole page.
 *
 * Laravel lists every table of the database to answer for one of them. HR asks
 * before it reads anything another plugin may not have brought, so a page
 * listed close to five hundred tables a hundred times over.
 */
class TableLookupTest extends TestCase
{
    private function remembered(): SchemaMemoService
    {
        $memo = new SchemaMemoService();
        Container::bind(SchemaMemoService::class, $memo);

        return $memo;
    }

    public function test_any_number_of_questions_list_the_tables_once(): void
    {
        Rows::table('mining_ledger');
        Rows::table('Corporation_Wallet_Journals');
        $this->remembered();

        $this->assertTrue(Schema::hasTable('mining_ledger'));
        $this->assertTrue(Schema::hasTable('corporation_wallet_journals'), 'MySQL on Windows keeps names its own way');
        $this->assertFalse(Schema::hasTable('seat_connector_users'));
        $this->assertFalse(Schema::hasTable('seat_connector_users'));

        $this->assertSame(1, Database::$lists);
    }

    public function test_a_tables_columns_are_read_once(): void
    {
        Rows::table('hr_manager_surveys', [['id' => 1, 'Vote_Value' => 'equal']]);
        $this->remembered();

        $this->assertTrue(Schema::hasColumn('hr_manager_surveys', 'vote_value'));
        $this->assertFalse(Schema::hasColumn('hr_manager_surveys', 'colour'));
        $this->assertSame(['id', 'Vote_Value'], Schema::getColumnListing('hr_manager_surveys'));

        $this->assertSame(1, Database::$lists);
    }

    /** A migration that has just run is the one moment the answer changes. */
    public function test_a_table_made_meanwhile_is_seen_once_the_memory_is_dropped(): void
    {
        $memo = $this->remembered();
        $this->assertFalse(Schema::hasTable('hr_manager_timeline'));

        Rows::table('hr_manager_timeline');
        $this->assertFalse(Schema::hasTable('hr_manager_timeline'));

        $memo->forget();
        $this->assertTrue(Schema::hasTable('hr_manager_timeline'));
    }

    public function test_without_the_memory_the_database_is_asked(): void
    {
        Rows::table('mining_ledger');

        $this->assertTrue(Schema::hasTable('mining_ledger'));
        $this->assertFalse(Schema::hasTable('mining_taxes'));
    }

    /**
     * One file that goes back to Laravel's own costs a listing per question,
     * and nothing about the page would look wrong.
     */
    public function test_nothing_outside_the_migrations_asks_laravel_directly(): void
    {
        $src = dirname(__DIR__, 2) . '/src';
        $allowed = ['Support/Schema.php', 'Services/SchemaMemoService.php'];
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
            if ($file->getExtension() !== 'php' || str_starts_with($path, 'Database/') || in_array($path, $allowed, true)) {
                continue;
            }
            if (preg_match('/Support\\\\Facades\\\\(Schema\b|\{[^}]*\bSchema\b)/', (string) file_get_contents($file->getPathname()))) {
                $found[] = $path;
            }
        }

        $this->assertSame([], $found);
    }
}
