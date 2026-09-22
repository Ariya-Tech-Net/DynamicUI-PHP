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

    public static function timeCases(): array
    {
        //          typed by the admin => stored
        return [
            '24h'            => ['19:00', '19:00'],
            'no leading zero' => ['2:30', '02:30'],
            'pm'             => ['7:00 pm', '19:00'],
            'bare pm'        => ['8pm', '20:00'],
            'am'             => ['2:30 am', '02:30'],
            'midnight'       => ['12am', '00:00'],
            'noon'           => ['12pm', '12:00'],
            'spaced'         => ['  7 PM ', '19:00'],
        ];
    }

    /**
     * The admin types a time, not a cron field. "8pm" is a perfectly clear
     * answer to "when?" and rejecting it for want of a colon would be worse than
     * understanding it.
     */
    #[DataProvider('timeCases')]
    public function test_it_understands_how_people_write_times(string $typed, string $stored): void
    {
        $this->assertSame($stored, BackupSetting::normaliseTime($typed));
    }

    public function test_nonsense_times_are_dropped_not_stored(): void
    {
        foreach (['', 'lunchtime', '25:00', '7:99', 'null'] as $rubbish)
        {
            $this->assertNull(BackupSetting::normaliseTime($rubbish), $rubbish);
        }

        // A blank row is how a repeatable list says "no more", so the save keeps
        // the good rows rather than failing over the empty one.
        BackupSettingsWriter::save(['times' => ['7:00 pm', '', 'lunchtime', '2:30 am']]);

        $this->assertSame(['02:30', '19:00'], BackupSetting::current()->sendTimes());
    }

    public function test_mixed_minutes_become_separate_cron_expressions(): void
    {
        // A cron has ONE minute field, so 02:30 and 19:00 cannot share an
        // expression. They are grouped by minute instead.
        BackupSettingsWriter::save(['times' => ['2:30 am', '7:00 pm', '8pm']]);

        $expressions = BackupSetting::current()->cronExpressions();

        $this->assertEqualsCanonicalizing(
            ['30 2 * * *', '0 19,20 * * *'],
            $expressions,
        );
    }

    public function test_times_on_the_hour_collapse_to_one_expression(): void
    {
        // The common case must not produce four scheduler entries where one does.
        BackupSettingsWriter::save(['times' => ['00:00', '06:00', '12:00', '18:00']]);

        $this->assertSame(['0 0,6,12,18 * * *'], BackupSetting::current()->cronExpressions());
    }

    public function test_no_times_keeps_the_configured_slot(): void
    {
        config(['dynamic-ui.backup.schedule' => '17 3 * * *']);

        // An install that never opens the screen must keep the slot it already
        // had rather than jumping to a package default.
        $this->assertSame(['03:17'], BackupSetting::current()->sendTimes());
        $this->assertSame(['17 3 * * *'], BackupSetting::current()->cronExpressions());
    }

    public function test_clearing_every_time_falls_back_rather_than_never_running(): void
    {
        BackupSettingsWriter::save(['times' => ['7pm']]);
        BackupSettingsWriter::save(['times' => []]);

        // Empty means "no explicit times", not "never run" -- disabling is what
        // is_enabled is for, and a backup that silently stops is the worst
        // outcome this feature has.
        $this->assertNotEmpty(BackupSetting::current()->cronExpressions());
    }

    public function test_a_blank_password_keeps_the_stored_one(): void
    {
        BackupSettingsWriter::save(['zip_password' => 's3cret']);
        BackupSettingsWriter::save(['zip_password' => '', 'telegram_chat_id' => '42']);

        // Editing an unrelated field must not silently strip the encryption off
        // every future dump.
        $this->assertSame('s3cret', BackupSetting::current()->zipPassword());

        BackupSettingsWriter::save(['zip_password' => '-']);
        $this->assertNull(BackupSetting::current()->zipPassword());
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

        // And still answers a usable schedule, so the provider can register one.
        $this->assertNotEmpty($settings->sendTimes());
        $this->assertNotEmpty($settings->cronExpressions());
    }
}
