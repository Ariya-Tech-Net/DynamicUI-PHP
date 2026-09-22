<?php

namespace AriyaTech\DynamicUI\Tests\Backup;

use AriyaTech\DynamicUI\Models\Backup\BackupMessage;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use AriyaTech\DynamicUI\Support\BackupSettingsWriter;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The admin-controlled backup settings.
 *
 * Three behaviours here are load-bearing and none of them are obvious from the
 * column list:
 *
 *  - an install that has never opened the screen must behave EXACTLY as it did
 *    before the table existed, which is why every column is nullable and every
 *    read is "row ?? config";
 *  - a blank token means "keep the stored one", because the form never echoes a
 *    secret back and so "unchanged" and "cleared" look identical on the wire;
 *  - the schedule is derived from a count, so the count has to be a number of
 *    runs the day can actually be divided into.
 */
class BackupSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    public function test_an_untouched_install_falls_back_to_config(): void
    {
        config([
            'dynamic-ui.backup.telegram.token'   => 'cfg-token',
            'dynamic-ui.backup.telegram.chat_id' => 'cfg-chat',
            'dynamic-ui.backup.enabled'          => true,
        ]);

        $settings = BackupSetting::current();

        $this->assertFalse($settings->exists, 'no row should have been created');
        $this->assertSame('cfg-token', $settings->token());
        $this->assertSame('cfg-chat', $settings->chatId());
        $this->assertTrue($settings->enabled());

        // Keeping everything is the default: pruning deletes from a chat the
        // package does not own, so it must be asked for.
        $this->assertSame(0, $settings->keepLast());
    }

    public function test_a_saved_token_wins_over_config(): void
    {
        config(['dynamic-ui.backup.telegram.token' => 'cfg-token']);

        BackupSettingsWriter::save(['telegram_token' => 'admin-token']);

        $this->assertSame('admin-token', BackupSetting::current()->token());
    }

    public function test_a_blank_token_keeps_the_stored_one(): void
    {
        BackupSettingsWriter::save(['telegram_token' => 'admin-token']);

        // Editing the chat id and saving must not wipe a secret the admin never
        // saw. This is the whole reason the field renders a placeholder.
        BackupSettingsWriter::save(['telegram_token' => '', 'telegram_chat_id' => '999']);

        $settings = BackupSetting::current();
        $this->assertSame('admin-token', $settings->token());
        $this->assertSame('999', $settings->chatId());
    }

    public function test_a_dash_clears_the_token_back_to_config(): void
    {
        config(['dynamic-ui.backup.telegram.token' => 'cfg-token']);

        BackupSettingsWriter::save(['telegram_token' => 'admin-token']);
        BackupSettingsWriter::save(['telegram_token' => '-']);

        // Back to the configured token, not to a broken empty one.
        $this->assertSame('cfg-token', BackupSetting::current()->token());
    }

    public static function perDayCases(): array
    {
        //        per_day => expected number of runs a day
        return [
            '1'  => [1, 1],
            '2'  => [2, 2],
            '3'  => [3, 3],
            '4'  => [4, 4],
            '6'  => [6, 6],
            '8'  => [8, 8],
            '12' => [12, 12],
            '24' => [24, 24],
        ];
    }

    #[DataProvider('perDayCases')]
    public function test_the_schedule_runs_the_number_of_times_that_was_asked_for(int $perDay, int $expected): void
    {
        BackupSettingsWriter::save(['per_day' => $perDay]);

        $cron = BackupSetting::current()->cron();

        if ($perDay === 1)
        {
            // One a day keeps the configured slot rather than being moved.
            $this->assertSame(config('dynamic-ui.backup.schedule', '17 3 * * *'), $cron);
            return;
        }

        [, $hours] = explode(' ', $cron);
        $this->assertCount($expected, explode(',', $hours), "per_day={$perDay} produced [{$cron}]");
    }

    public function test_per_day_is_clamped_to_a_sane_range(): void
    {
        // Straight to the model, bypassing the writer's Rule::in -- a value that
        // reaches the column from a migration or a console poke must still yield
        // a usable cron rather than a division by zero or 100 runs a day.
        $settings = new BackupSetting(['per_day' => 999]);
        $this->assertSame(24, $settings->perDay());

        $settings = new BackupSetting(['per_day' => 0]);
        $this->assertSame(1, $settings->perDay());
    }

    public function test_pruning_keeps_the_newest_and_is_scoped_to_the_chat(): void
    {
        foreach (range(1, 5) as $i)
        {
            BackupMessage::create(['chat_id' => 'chat-a', 'message_id' => "a{$i}"]);
        }
        BackupMessage::create(['chat_id' => 'chat-b', 'message_id' => 'b1']);

        $stale = BackupMessage::prunable('chat-a', 2);

        // The two newest survive; the three oldest go, oldest first.
        $this->assertSame(['a1', 'a2', 'a3'], $stale->pluck('message_id')->all());

        // Never touches another chat -- pointing backups somewhere new must not
        // make the package delete from a chat its bot may have left.
        $this->assertTrue(BackupMessage::prunable('chat-b', 2)->isEmpty());
    }

    public function test_keep_everything_prunes_nothing(): void
    {
        BackupMessage::create(['chat_id' => 'chat-a', 'message_id' => 'a1']);

        // 0 is "keep everything". An accidental 0 must prune NOTHING rather than
        // everything, which is the direction that loses data.
        $this->assertTrue(BackupMessage::prunable('chat-a', 0)->isEmpty());
        $this->assertTrue(BackupMessage::prunable('chat-a', -3)->isEmpty());
    }

    public function test_settings_survive_a_missing_table(): void
    {
        // current() is reached from the service provider, which runs during the
        // very `migrate` that creates this table. It must degrade, not explode.
        $this->app['db']->connection()->getSchemaBuilder()->drop('dynamic_ui_backup_settings');

        $settings = BackupSetting::current();

        $this->assertFalse($settings->exists);
        $this->assertSame(1, $settings->perDay());
    }
}
