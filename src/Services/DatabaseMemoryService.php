<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\DB;

/**
 * How much memory the database may use, and how much this server could give it.
 *
 * MariaDB takes 128 MB when nobody tells it otherwise. A few years of SeAT no
 * longer fit in that, so it reads the same rows from disk over and over, and
 * every page waits for it.
 *
 * This only reads. The setting is in a file of the server's, so Help says what
 * to write in it.
 */
class DatabaseMemoryService
{
    public const MB = 1048576;

    public const GB = 1073741824;

    /**
     * What is set, how much data there is, and what would suit this server.
     *
     * @return array{set:int, data:int, ram:?int, suggested:int, enough:bool, setting:string}|null null when the database does not say
     */
    public function read(): ?array
    {
        try {
            $set = $this->memorySet();
            $data = $this->dataSize();
        } catch (\Throwable $e) {
            return null;
        }

        if ($set <= 0 || $data <= 0) {
            return null;
        }

        $ram = $this->serverRam();
        $suggested = self::suggest($data, $ram);
        // More than all of the data plus a little brings nothing today,
        // whatever there would be room for.
        $enough = $set >= min($suggested, (int) ($data * 1.1));

        return [
            'set'       => $set,
            'data'      => $data,
            'ram'       => $ram,
            'suggested' => $suggested,
            'enough'    => $enough,
            // The lines to copy never turn down what somebody has already set.
            'setting'   => self::setting($enough ? $set : $suggested),
        ];
    }

    /** Twice the data, so it has room to grow, but never more than the server's share. */
    public static function suggest(int $data, ?int $ram): int
    {
        $room = self::step($data * 2, true);

        return $ram === null ? $room : min($room, self::share($ram));
    }

    /**
     * What a server can give its database while SeAT and its workers run on it
     * too: a quarter, and an eighth where there is hardly enough for SeAT.
     *
     * Linux keeps a few percent for itself and calls a 32 GB server 31. Without
     * making up for that, every server would be told one step less.
     */
    public static function share(int $ram): int
    {
        return self::step((int) ($ram * 1.06 / ($ram < 3 * self::GB ? 8 : 4)), false);
    }

    /** "4.2 GB", for people. */
    public static function size(int $bytes): string
    {
        return $bytes < self::GB
            ? round($bytes / self::MB) . ' MB'
            : round($bytes / self::GB, 1) . ' GB';
    }

    /** "8G", the way MariaDB wants it. */
    public static function setting(int $bytes): string
    {
        return $bytes % self::GB === 0 ? intdiv($bytes, self::GB) . 'G' : intdiv($bytes, self::MB) . 'M';
    }

    /** Whole gigabytes, and steps of 128 MB below one. Never less than MariaDB takes by itself. */
    private static function step(int $bytes, bool $up): int
    {
        $unit = $bytes >= self::GB ? self::GB : 128 * self::MB;
        $steps = $up ? ceil($bytes / $unit) : floor($bytes / $unit);

        return max(128 * self::MB, (int) $steps * $unit);
    }

    protected function memorySet(): int
    {
        return (int) (DB::selectOne('SELECT @@innodb_buffer_pool_size AS bytes')->bytes ?? 0);
    }

    /**
     * SeAT's lists of finished and failed jobs are left out: nobody clears them,
     * so they can be several times the size of everything a page reads.
     */
    protected function dataSize(): int
    {
        return (int) (DB::selectOne(
            'SELECT SUM(data_length + index_length) AS bytes FROM information_schema.tables '
            . "WHERE table_schema = DATABASE() AND table_name NOT IN ('failed_jobs', 'job_batches')"
        )->bytes ?? 0);
    }

    /** The RAM of the server the database is on, or null when that is another one. */
    protected function serverRam(): ?int
    {
        $host = config('database.connections.' . config('database.default') . '.host');

        // SeAT's Docker setup calls it "mariadb". A name with a dot, or any
        // address but the local one, is another machine.
        if (is_string($host) && !in_array($host, ['127.0.0.1', '::1'], true) && preg_match('/[.:]/', $host)) {
            return null;
        }

        return self::ramIn((string) @file_get_contents('/proc/meminfo'));
    }

    public static function ramIn(string $meminfo): ?int
    {
        return preg_match('/^MemTotal:\s+(\d+) kB/m', $meminfo, $m) ? (int) $m[1] * 1024 : null;
    }
}
