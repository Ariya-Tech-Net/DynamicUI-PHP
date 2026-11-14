<?php

namespace AriyaTech\DynamicUI\Support;

use Throwable;

/**
 * A snapshot of the machine the API runs on: CPU, memory, disk, load and uptime
 * (§12.11), for the dashboard's server-status card.
 *
 * Read straight from `/proc` and PHP's own disk functions — no shell, no extension,
 * nothing to install. Off Linux (or inside a sandbox that hides `/proc`) a reading
 * that cannot be taken is NULL, never a zero: a CPU at "0%" is a claim, an absent
 * value is the honest answer, and the card leaves that meter out.
 *
 * CPU usage needs two samples of `/proc/stat`, so a snapshot waits `$sampleMs` (a
 * quarter second by default) between them. The card polls every few seconds, so a
 * moving average across polls would also work, but would need state between
 * requests — two reads in one request keep this stateless.
 */
class ServerStatus
{
    public function __construct(
        private readonly string $proc = '/proc',
        private readonly ?string $diskPath = null,
        private readonly int $sampleMs = 250,
    ) {
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        return [
            'hostname' => $this->safe(fn () => gethostname() ?: null),
            'os'       => php_uname('s') . ' ' . php_uname('r'),
            'php'      => PHP_VERSION,
            'uptime'   => $this->safe(fn () => $this->uptime()),
            'cpu'      => $this->safe(fn () => $this->cpu()),
            'memory'   => $this->safe(fn () => $this->memory()),
            'disk'     => $this->safe(fn () => $this->disk()),
            'taken_at' => now()->toIso8601String(),
        ];
    }

    /** @return array{percent: float|null, cores: int|null, load: array<int, float>|null}|null */
    private function cpu(): ?array
    {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        $first = $this->cpuTimes();
        $percent = null;

        if ($first !== null)
        {
            usleep($this->sampleMs * 1000);
            $second = $this->cpuTimes();

            if ($second !== null && $second['total'] > $first['total'])
            {
                $busy = ($second['total'] - $second['idle']) - ($first['total'] - $first['idle']);
                $percent = round(max(0, min(100, $busy / ($second['total'] - $first['total']) * 100)), 1);
            }
        }

        $cores = $this->cores();

        if ($percent === null && $cores === null && $load === false)
        {
            return null;
        }

        return [
            'percent' => $percent,
            'cores'   => $cores,
            'load'    => $load === false ? null : array_map(fn ($v) => round((float) $v, 2), $load),
        ];
    }

    /** The aggregate `cpu` line of /proc/stat: idle (idle + iowait) and total jiffies. */
    private function cpuTimes(): ?array
    {
        $line = strtok((string) $this->read('stat'), "\n");

        if (!is_string($line) || !str_starts_with($line, 'cpu '))
        {
            return null;
        }

        $values = array_map('intval', preg_split('/\s+/', trim(substr($line, 4))));

        // user nice system idle iowait irq softirq steal (guest columns are already in user)
        $values = array_slice($values, 0, 8);

        return ['idle' => ($values[3] ?? 0) + ($values[4] ?? 0), 'total' => array_sum($values)];
    }

    private function cores(): ?int
    {
        $info = $this->read('cpuinfo');

        if ($info === null)
        {
            return null;
        }

        $count = preg_match_all('/^processor\s*:/m', $info);

        return $count > 0 ? $count : null;
    }

    /** @return array{total: int, used: int, available: int, percent: float, swap_total: int|null, swap_used: int|null}|null */
    private function memory(): ?array
    {
        $info = $this->read('meminfo');

        if ($info === null || !preg_match_all('/^(\w+):\s+(\d+)\s*kB/m', $info, $matches))
        {
            return null;
        }

        $kb = array_combine($matches[1], array_map('intval', $matches[2]));
        $total = ($kb['MemTotal'] ?? 0) * 1024;

        if ($total <= 0)
        {
            return null;
        }

        // MemAvailable is the kernel's own estimate of what can be handed out without
        // swapping. "Free" alone counts the page cache as used and reads as a full
        // machine on any server that has been up for a day.
        $available = ($kb['MemAvailable'] ?? (($kb['MemFree'] ?? 0) + ($kb['Cached'] ?? 0) + ($kb['Buffers'] ?? 0))) * 1024;
        $used = max(0, $total - $available);
        $swapTotal = isset($kb['SwapTotal']) ? $kb['SwapTotal'] * 1024 : null;

        return [
            'total'      => $total,
            'used'       => $used,
            'available'  => $available,
            'percent'    => round($used / $total * 100, 1),
            'swap_total' => $swapTotal,
            'swap_used'  => $swapTotal !== null ? max(0, $swapTotal - ($kb['SwapFree'] ?? 0) * 1024) : null,
        ];
    }

    /** @return array{path: string, total: int, used: int, free: int, percent: float}|null */
    private function disk(): ?array
    {
        $path = $this->diskPath ?? (function_exists('base_path') ? base_path() : '/');
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if (!$total || $free === false)
        {
            return null;
        }

        $used = $total - $free;

        return [
            'path'    => $path,
            'total'   => (int) $total,
            'used'    => (int) $used,
            'free'    => (int) $free,
            'percent' => round($used / $total * 100, 1),
        ];
    }

    private function uptime(): ?int
    {
        $raw = $this->read('uptime');

        return $raw !== null && is_numeric($first = strtok($raw, ' ')) ? (int) $first : null;
    }

    private function read(string $file): ?string
    {
        $path = rtrim($this->proc, '/') . '/' . $file;
        $content = is_readable($path) ? @file_get_contents($path) : false;

        return is_string($content) && $content !== '' ? $content : null;
    }

    /** One unreadable value must not cost the card the others. */
    private function safe(callable $read): mixed
    {
        try
        {
            return $read();
        }
        catch (Throwable)
        {
            return null;
        }
    }
}
