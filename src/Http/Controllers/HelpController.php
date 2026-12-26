<?php

namespace HrManager\Http\Controllers;

use HrManager\Services\DatabaseMemoryService;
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
     *
     * What the database has for memory is for the people who run the server.
     */
    public function index()
    {
        $versionStatus = app(VersionChecker::class)->getStatus();
        $ecosystem = PluginStatus::forHelp();

        $databaseMemory = auth()->user()?->can('global.superuser') ? app(DatabaseMemoryService::class)->read() : null;

        return view('hr-manager::help.index', compact('versionStatus', 'ecosystem', 'databaseMemory'));
    }
}
