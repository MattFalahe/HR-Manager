<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\Log;

/**
 * Drops the copies Laravel keeps of HR's pages, so an update always shows.
 *
 * Laravel prepares a page the first time it is opened and prepares it again
 * only when the page's file is newer than that copy. A plugin's files carry the
 * date of the release, not the day they were installed. Open a page after the
 * release was made but before updating, and the copy of the old version is the
 * newer of the two, so it stays until the release after that. SeAT keeps the
 * copies through a restart and never clears them.
 */
class PreparedPagesService
{
    /** @return int how many were dropped */
    public function forget(): int
    {
        $dropped = 0;
        $kept = 0;

        try {
            $compiler = app('blade.compiler');

            foreach (app('view')->getFinder()->getHints()['hr-manager'] ?? [] as $folder) {
                if (!is_dir($folder)) {
                    continue;
                }

                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
                foreach ($files as $file) {
                    if (!str_ends_with($file->getFilename(), '.blade.php')) {
                        continue;
                    }

                    // A copy is named after the path exactly as Laravel puts it
                    // together, so this one has to be put together the same way.
                    $copy = $compiler->getCompiledPath($folder . '/' . str_replace('\\', '/', $files->getSubPathname()));
                    if (is_file($copy)) {
                        @unlink($copy) ? $dropped++ : $kept++;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not drop the prepared pages: ' . $e->getMessage());
        }

        if ($kept > 0) {
            Log::warning('[HR Manager] ' . $kept . ' prepared pages could not be removed and may still show the version before an update. Run php artisan view:clear as the user the web server runs as.');
        }

        return $dropped;
    }
}
