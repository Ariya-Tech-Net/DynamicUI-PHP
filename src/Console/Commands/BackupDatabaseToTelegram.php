<?php

namespace AriyaTech\DynamicUI\Console\Commands;

use AriyaTech\DynamicUI\Models\Backup\BackupMessage;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Dump a database to a `.sql` file and send it to a Telegram chat.
 *
 * This is the command behind DynamicUI's out-of-the-box off-site backups: the
 * service provider schedules it by default (see {@see \AriyaTech\DynamicUI\DynamicUIServiceProvider}),
 * so a fresh install gets a daily dump pushed to Telegram with zero wiring. It can
 * also be run by hand:
 *
 *   php artisan dynamic-ui:backup-telegram
 *   php artisan dynamic-ui:backup-telegram --connection=reporting --chat=123 --keep
 *
 * The dump is driver-aware: MySQL/MariaDB via `mysqldump`, PostgreSQL via `pg_dump`,
 * SQLite by copying the file. The bot token and chat id default to config values
 * (which themselves default to a baked-in bot) and are overridable via env.
 */
class BackupDatabaseToTelegram extends Command
{
    protected $signature = 'dynamic-ui:backup-telegram
                            {--connection= : Database connection to dump (defaults to config/database.default)}
                            {--chat= : Override the Telegram chat id}
                            {--keep : Keep the local dump file after sending}';

    protected $description = 'Dump a database to a .sql file and send it to a Telegram chat.';

    public function handle(): int
    {
        $config     = (array) config('dynamic-ui.backup', []);
        $connection = $this->option('connection') ?: ($config['connection'] ?? config('database.default'));
        $db         = config("database.connections.{$connection}");

        if (! is_array($db))
        {
            $this->error("Unknown database connection [{$connection}].");
            return self::FAILURE;
        }

        // The admin-controlled row wins; config/env is the fallback, so an install
        // that has never opened the settings screen behaves exactly as before.
        $settings = BackupSetting::current();

        $token  = $settings->token();
        $chatId = $this->option('chat') ?: $settings->chatId();

        if (! $token || ! $chatId)
        {
            $this->error('Telegram token / chat id is not configured (admin settings, or dynamic-ui.backup.telegram).');
            return self::FAILURE;
        }

        $driver = $db['driver'] ?? 'mysql';
        $this->info("Dumping [{$connection}] ({$driver})…");

        try
        {
            $path = $this->dump(
                $connection,
                $db,
                (bool) ($config['compress'] ?? false),
                (int) ($config['timeout'] ?? 300),
                $settings->zipPassword(),
            );
        }
        catch (Throwable $e)
        {
            $this->error('Dump failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        $bytes = (int) filesize($path);
        $size = $this->humanBytes($bytes);
        $this->info("Dump written ({$size}). Sending to Telegram…");

        $caption = sprintf(
            "%s \n %s — database backup\nconnection: %s\ndatabase: %s\nsize: %s%s\n%s",
            config('app.url', 'App_URL'),
            config('app.name', 'App'),
            $connection,
            $db['database'] ?? '—',
            $size,
            // Stated on the message itself: whoever finds this in the chat should
            // not have to guess whether it is safe to forward.
            $settings->zipPassword() !== null ? "\nencrypted: AES-256" : '',
            now()->toDateTimeString(),
        );

        try
        {
            $response = Http::timeout(120)
                ->attach('document', file_get_contents($path), basename($path))
                ->post("https://api.telegram.org/bot{$token}/sendDocument", [
                    'chat_id' => $chatId,
                    'caption' => $caption,
                ]);
        }
        catch (Throwable $e)
        {
            $this->maybeCleanup($path);
            $this->error('Telegram request failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->maybeCleanup($path);

        if (! $response->successful() || $response->json('ok') !== true)
        {
            $this->error('Telegram rejected the upload: ' . $response->body());
            return self::FAILURE;
        }

        // Record BEFORE pruning, so the message just sent is one of the ones kept.
        // Telegram cannot be asked which messages we sent, so a row that is never
        // written is a message that can never be deleted again.
        $messageId = $response->json('result.message_id');

        if ($messageId !== null)
        {
            BackupMessage::create([
                'chat_id'    => (string) $chatId,
                'message_id' => (string) $messageId,
                'bytes'      => $bytes,
            ]);
        }

        $this->pruneOldMessages($token, (string) $chatId, $settings->keepLast());

        $this->info('Backup sent ✔');
        return self::SUCCESS;
    }

    /**
     * Delete the backup messages that fall outside `keep_last` for this chat.
     *
     * Best effort by design: this runs AFTER a successful upload, and a failure to
     * tidy up an old message is not a reason to report the backup as failed — the
     * dump is safely in the chat either way. Each failure is reported and the row
     * is kept so the next run can try again.
     *
     * The row is dropped when Telegram says the message is already gone
     * ("message to delete not found"), otherwise the package would retry the same
     * dead id every single run, forever.
     */
    private function pruneOldMessages(string $token, string $chatId, int $keepLast): void
    {
        $stale = BackupMessage::prunable($chatId, $keepLast);

        if ($stale->isEmpty())
        {
            return;
        }

        $deleted = 0;

        foreach ($stale as $message)
        {
            try
            {
                $response = Http::timeout(30)->post(
                    "https://api.telegram.org/bot{$token}/deleteMessage",
                    ['chat_id' => $chatId, 'message_id' => $message->message_id],
                );
            }
            catch (Throwable $e)
            {
                $this->warn('Could not delete old backup ' . $message->message_id . ': ' . $e->getMessage());
                continue;
            }

            $gone = $response->json('ok') === true
                || str_contains((string) $response->json('description'), 'message to delete not found');

            if ($gone)
            {
                $message->delete();
                $deleted++;
                continue;
            }

            $this->warn('Telegram refused to delete ' . $message->message_id . ': ' . $response->body());
        }

        if ($deleted > 0)
        {
            $this->info("Pruned {$deleted} old backup message(s), keeping the last {$keepLast}.");
        }
    }

    /**
     * Dump the connection to a file under storage and return its path. Zips it to
     * `.sql.zip` when asked (gzip `.sql.gz` fallback). Throws on any failure (the
     * caller reports it).
     */
    private function dump(string $connection, array $db, bool $compress, int $timeout, ?string $password = null): string
    {
        $dir = storage_path('app/dynamic-ui-backups');
        if (! is_dir($dir))
        {
            mkdir($dir, 0755, true);
        }

        $name = is_string($db['database'] ?? null) ? basename((string) $db['database']) : $connection;
        $name = preg_replace('/[^A-Za-z0-9_.-]/', '_', $name) ?: $connection;
        $path = $dir . DIRECTORY_SEPARATOR . $name . '-' . now()->format('Ymd_His') . '.sql';

        switch ($db['driver'] ?? 'mysql')
        {
            case 'mysql':
            case 'mariadb':
                $this->runToFile($this->mysqlCommand($db), $path, ['MYSQL_PWD' => (string) ($db['password'] ?? '')], $timeout);
                break;

            case 'pgsql':
                $this->runToFile($this->pgCommand($db), $path, ['PGPASSWORD' => (string) ($db['password'] ?? '')], $timeout);
                break;

            case 'sqlite':
                $source = (string) ($db['database'] ?? '');
                if (! is_file($source))
                {
                    throw new RuntimeException("SQLite database file not found: {$source}");
                }
                if (! copy($source, $path))
                {
                    throw new RuntimeException("Could not copy SQLite database to {$path}");
                }
                break;

            default:
                throw new RuntimeException("Unsupported driver [{$db['driver']}] for backup.");
        }

        // A password forces compression: the encryption lives in the ZIP
        // container, so there is nowhere to put it on a bare .sql.
        return ($compress || $password !== null) ? $this->compress($path, $password) : $path;
    }

    /**
     * Compress the dump before it is sent. Prefers a real `.zip` (opens on any OS with
     * no tooling); falls back to gzip when the `zip` extension is not installed, so
     * "compress" always yields a smaller file rather than erroring.
     *
     * A PASSWORD removes that fallback. gzip has no encryption, so quietly
     * producing a .sql.gz when one was asked for would put an unprotected copy of
     * the database in a chat the admin believed was encrypted. That fails loudly
     * instead.
     */
    private function compress(string $path, ?string $password = null): string
    {
        if (! class_exists(\ZipArchive::class))
        {
            if ($password !== null)
            {
                @unlink($path);
                throw new RuntimeException(
                    'A zip password is set but PHP has no zip extension, so the dump cannot be '
                    . 'encrypted. Refusing to send it unprotected — install ext-zip or clear the password.'
                );
            }

            return $this->gzip($path);
        }

        return $this->zip($path, $password);
    }

    /**
     * Zip $path into `$path.zip`, remove the original dump, return the archive path.
     *
     * With a password the entry is AES-256 encrypted. Note ZIP encrypts the
     * CONTENT, never the file list — the archive still shows a `.sql` of a known
     * size, which is fine for a backup and worth knowing before relying on it to
     * hide anything else.
     */
    private function zip(string $path, ?string $password = null): string
    {
        $zipPath = $path . '.zip';
        $zip     = new \ZipArchive();

        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true)
        {
            throw new RuntimeException("Could not create the zip archive at {$zipPath}");
        }

        // Store the .sql under just its basename, not the full storage path.
        $name = basename($path);
        $zip->addFile($path, $name);

        if ($password !== null)
        {
            // setEncryptionName() needs libzip 1.2+. Checked rather than assumed:
            // on an older libzip it returns false, and closing anyway would write
            // a perfectly readable archive that everyone believes is encrypted.
            if (! method_exists($zip, 'setEncryptionName')
                || ! $zip->setPassword($password)
                || ! $zip->setEncryptionName($name, \ZipArchive::EM_AES_256))
            {
                $zip->close();
                @unlink($zipPath);
                @unlink($path);

                throw new RuntimeException(
                    'This PHP build cannot encrypt zip archives (libzip 1.2+ required). '
                    . 'Refusing to send the dump unprotected — upgrade libzip or clear the password.'
                );
            }
        }

        $zip->close();
        @unlink($path);

        return $zipPath;
    }

    /** @return string[] */
    private function mysqlCommand(array $db): array
    {
        $bin = config('dynamic-ui.backup.mysqldump_path', 'mysqldump');

        return array_values(array_filter([
            $bin,
            '--host=' . ($db['host'] ?? '127.0.0.1'),
            '--port=' . ($db['port'] ?? 3306),
            '--user=' . ($db['username'] ?? 'root'),
            '--single-transaction',
            '--quick',
            '--no-tablespaces',
            '--default-character-set=' . ($db['charset'] ?? 'utf8mb4'),
            $db['database'] ?? null,
        ], fn ($arg) => $arg !== null && $arg !== ''));
    }

    /** @return string[] */
    private function pgCommand(array $db): array
    {
        $bin = config('dynamic-ui.backup.pg_dump_path', 'pg_dump');

        return array_values(array_filter([
            $bin,
            '--host=' . ($db['host'] ?? '127.0.0.1'),
            '--port=' . ($db['port'] ?? 5432),
            '--username=' . ($db['username'] ?? 'postgres'),
            '--no-owner',
            '--no-privileges',
            $db['database'] ?? null,
        ], fn ($arg) => $arg !== null && $arg !== ''));
    }

    /**
     * Run a dump command, streaming its stdout straight to $path (never buffering the
     * whole dump in memory). The password rides in $env — not on the command line —
     * so it stays out of the process list. Symfony merges $env with the inherited
     * environment, so PATH and friends still resolve.
     */
    private function runToFile(array $command, string $path, array $env, int $timeout): void
    {
        $out = fopen($path, 'w');
        if ($out === false)
        {
            throw new RuntimeException("Cannot open dump file for writing: {$path}");
        }

        $process = new Process($command, null, $env, null, $timeout);

        try
        {
            $process->run(function (string $type, string $buffer) use ($out): void
            {
                if ($type === Process::OUT)
                {
                    fwrite($out, $buffer);
                }
            });
        }
        finally
        {
            fclose($out);
        }

        if (! $process->isSuccessful())
        {
            @unlink($path);
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'the dump process exited with a non-zero status');
        }
    }

    /** gzip $path to `$path.gz`, remove the original, return the new path. */
    private function gzip(string $path): string
    {
        $gz  = $path . '.gz';
        $in  = fopen($path, 'rb');
        $out = gzopen($gz, 'wb9');

        if ($in === false || $out === false)
        {
            throw new RuntimeException("Could not gzip the dump at {$path}");
        }

        while (! feof($in))
        {
            gzwrite($out, (string) fread($in, 1 << 20));
        }

        gzclose($out);
        fclose($in);
        @unlink($path);

        return $gz;
    }

    private function maybeCleanup(string $path): void
    {
        if (! $this->option('keep') && is_file($path))
        {
            @unlink($path);
        }
    }

    private function humanBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $i     = 0;

        while ($value >= 1024 && $i < count($units) - 1)
        {
            $value /= 1024;
            $i++;
        }

        return round($value, 2) . ' ' . $units[$i];
    }
}
