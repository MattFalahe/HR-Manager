<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\SurveyService;
use HrManager\Tests\TestCase;

/**
 * Running surveys has a permission of its own, for somebody who is not a
 * director. Directors and admins never need it.
 */
class SurveyPermissionTest extends TestCase
{
    private function holding(string ...$permissions): object
    {
        return new class($permissions) {
            public function __construct(private array $permissions)
            {
            }

            public function can(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        };
    }

    public function test_who_may_run_surveys(): void
    {
        foreach (['surveys', 'director', 'admin'] as $enough) {
            $this->assertTrue(SurveyService::mayRun($this->holding("hr-manager.{$enough}")), $enough);
        }
        $this->assertFalse(SurveyService::mayRun($this->holding(
            'hr-manager.view', 'hr-manager.member', 'hr-manager.recruiter', 'hr-manager.personnel'
        )));
        $this->assertFalse(SurveyService::mayRun(null));
    }

    /** What people said goes with the survey for good, so that takes a director. */
    public function test_who_may_delete_answers(): void
    {
        foreach (['director', 'admin'] as $enough) {
            $this->assertTrue(SurveyService::mayDeleteAnswers($this->holding("hr-manager.{$enough}")), $enough);
        }
        $this->assertFalse(SurveyService::mayDeleteAnswers($this->holding('hr-manager.surveys', 'hr-manager.personnel')));
        $this->assertFalse(SurveyService::mayDeleteAnswers(null));
    }

    /** The heading used to need Recruiter, which hid every entry under it. */
    public function test_the_menu_lets_them_in(): void
    {
        $menu = require dirname(__DIR__, 2) . '/src/Config/Menu/package.sidebar.php';
        $this->assertContains('hr-manager.surveys', (array) $menu['hr-manager']['permission']);

        $open = array_filter($menu['hr-manager']['entries'], fn (array $entry) => in_array('hr-manager.surveys', (array) $entry['permission'], true));
        $this->assertSame(['hr-manager.member-content'], array_values(array_column($open, 'route')));
    }

    public function test_every_permission_has_its_words(): void
    {
        $permissions = require dirname(__DIR__, 2) . '/src/Config/Permissions/hr-manager.permissions.php';
        $words = require dirname(__DIR__, 2) . '/src/Resources/lang/en/permissions.php';
        $this->assertArrayHasKey('surveys', $permissions);
        foreach ($permissions as $permission) {
            foreach (['label', 'description'] as $part) {
                $this->assertArrayHasKey(str_replace('hr-manager::permissions.', '', $permission[$part]), $words);
            }
        }
    }
}
