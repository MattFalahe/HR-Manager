<?php

// Laravel's global helpers that the services call unqualified. collect() comes
// from illuminate/collections, so only these are needed.

use Carbon\Carbon;

if (!function_exists('now')) {
    /**
     * Real Carbon, so Carbon::setTestNow() in a test fixes the clock and every
     * "days since" figure is the same on every run.
     */
    function now($timezone = null): Carbon
    {
        return Carbon::now($timezone);
    }
}

if (!function_exists('app')) {
    function app($abstract = null)
    {
        return HrManager\Tests\Fake\Container::get($abstract);
    }
}

if (!function_exists('route')) {
    function route(string $name, $parameters = []): string
    {
        return 'https://seat.test/' . $name . '/' . implode('/', (array) $parameters);
    }
}

if (!function_exists('config')) {
    /** Nothing is configured, so every read gets the default it names. */
    function config(string $key, $default = null)
    {
        return $default;
    }
}

if (!function_exists('trans')) {
    /** The real English texts, so a key that is not there shows up in a test. */
    function trans(string $key, array $with = []): string
    {
        static $files = [];
        [$file, $line] = explode('.', substr($key, strlen('hr-manager::')), 2);
        $files[$file] ??= require dirname(__DIR__, 2) . '/src/Resources/lang/en/' . $file . '.php';

        $text = $files[$file][$line] ?? $key;
        foreach ($with as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }

        return $text;
    }
}

if (!function_exists('trans_choice')) {
    /** Enough of it for the one form HR writes: "{1}one|[0,*]any number". */
    function trans_choice(string $key, $number, array $with = []): string
    {
        [$one, $many] = explode('|', trans($key, $with));

        return (int) $number === 1 ? preg_replace('/^\{1\}\s*/', '', $one) : preg_replace('/^\[0,\*\]\s*/', '', $many);
    }
}
