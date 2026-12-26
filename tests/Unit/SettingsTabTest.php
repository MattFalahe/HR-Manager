<?php

namespace HrManager\Tests\Unit;

use HrManager\Tests\TestCase;

/**
 * Saving a settings form goes back to the tab the form is on. The controller
 * names that tab by hand, so a form added to the page and not to that list
 * drops whoever saves it on General.
 */
class SettingsTabTest extends TestCase
{
    public function test_every_settings_form_goes_back_to_its_own_tab(): void
    {
        $view = file_get_contents(__DIR__ . '/../../src/Resources/views/settings/index.blade.php');
        $code = file_get_contents(__DIR__ . '/../../src/Http/Controllers/SettingsController.php');

        preg_match_all('/class="tab-pane[^"]*" id="([\w-]+)"|name="(\w+_form)" value="1"/', $view, $found, PREG_SET_ORDER);

        $on = [];
        $pane = null;
        foreach ($found as $match) {
            if ($match[1] !== '') {
                $pane = $match[1];
            } else {
                $on[$match[2]] = $pane;
            }
        }

        $this->assertGreaterThan(10, count($on));

        $this->assertSame(1, preg_match('/\$tab = match \(true\) \{(.*?)\n        \};/s', $code, $list));
        preg_match_all("/((?:\\\$request->has\('\w+'\),?\s*)+)=> '([\w-]+)'/", $list[1], $arms, PREG_SET_ORDER);

        $back = [];
        foreach ($arms as $arm) {
            preg_match_all("/has\('(\w+)'\)/", $arm[1], $forms);
            foreach ($forms[1] as $form) {
                $back[$form] = $arm[2];
            }
        }

        ksort($on);
        ksort($back);
        $this->assertSame($on, $back);
    }
}
