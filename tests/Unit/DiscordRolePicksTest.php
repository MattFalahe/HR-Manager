<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\DiscordRoleResolver;
use HrManager\Tests\TestCase;

/**
 * Discord roles somebody picked in Settings.
 *
 * The form posts only the boxes it draws, so with SeAT Connector switched off
 * for a while, saving anything else on it used to forget every one of them.
 */
class DiscordRolePicksTest extends TestCase
{
    private const LISTED = [['id' => '11', 'name' => 'Director', 'color' => '#ff0000'], ['id' => '12', 'name' => 'FC', 'color' => null]];

    public function test_a_saved_role_missing_from_the_list_still_gets_a_box(): void
    {
        $shown = DiscordRoleResolver::withSaved(self::LISTED, ['12', '99']);
        $this->assertSame(self::LISTED, array_slice($shown, 0, 2), 'the list itself stays as it is');
        $this->assertSame([['id' => '99', 'unlisted' => true]], array_slice($shown, 2));
    }

    public function test_without_any_list_the_saved_roles_are_all_there_is(): void
    {
        $this->assertSame(['11', '99'], array_column(DiscordRoleResolver::withSaved([], ['11', 99, '99', '']), 'id'));
        $this->assertSame([], DiscordRoleResolver::withSaved([], []));
        $this->assertSame(self::LISTED, DiscordRoleResolver::withSaved(self::LISTED, []));
    }

    public function test_both_forms_draw_the_saved_roles(): void
    {
        $views = dirname(__DIR__, 2) . '/src/Resources/views/settings/';
        foreach (['index.blade.php' => 'sensitive_discord_roles[]', 'partials/_onboarding_corp.blade.php' => 'onboarding_roles['] as $view => $field) {
            $page = file_get_contents($views . $view);
            $list = substr($page, 0, strpos($page, 'name="' . $field));
            preg_match_all('/@foreach\((\$\w+) as \$role\)/', $list, $loops);
            $drawn = end($loops[1]);
            $this->assertStringContainsString($drawn . ' = \HrManager\Services\DiscordRoleResolver::withSaved(', $list, $view);
        }
    }
}
