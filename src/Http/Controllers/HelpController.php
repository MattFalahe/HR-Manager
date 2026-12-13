<?php

namespace HrManager\Http\Controllers;

use HrManager\Services\Ecosystem\PluginStatus;
use HrManager\Services\VersionChecker;
use Illuminate\Routing\Controller;

class HelpController extends Controller
{
    /**
     * Display the help and documentation page.
     *
     * Injects the VersionChecker result so the Overview tab's Version
     * Status card can render installed-vs-latest at a glance. Cached
     * for 6 hours and resilient to Packagist outages — the page still
     * renders if the network call fails.
     *
     * The plugin list is checked once per page load, against this server
     * only, so the page never waits on anybody else for it.
     */
    public function index()
    {
        $versionStatus = app(VersionChecker::class)->getStatus();
        $ecosystem = PluginStatus::forHelp();

        return view('hr-manager::help.index', compact('versionStatus', 'ecosystem'));
    }
}
