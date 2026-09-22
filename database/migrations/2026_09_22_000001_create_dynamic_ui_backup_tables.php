<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Admin-controlled settings for the Telegram database backup.
 *
 * The backup used to be configurable only through env and `config/dynamic-ui.php`,
 * which meant changing the bot token or the schedule was a deploy. These two
 * tables move that decision to whoever is signed into the admin panel.
 *
 * Both tables are prefixed `dynamic_ui_` because this is the FIRST state the
 * package has ever owned — it has shipped as a pure schema/UI library until now,
 * and a table called `backup_settings` in someone else's database is a collision
 * waiting to happen.
 *
 * Config remains the FALLBACK, not the loser: an install that never opens the
 * screen keeps behaving exactly as it does today, and a host that pins the token
 * in env can still do so by leaving the column null.
 */
return new class () extends Migration
{
    public function up(): void
    {
        Schema::create('dynamic_ui_backup_settings', function (Blueprint $table) {
            $table->id();

            // Nullable throughout: null means "fall back to config/env", which is
            // what keeps an existing install working before anyone visits the
            // screen. Empty string is NOT the same as null here, so the command
            // treats a blank as unset rather than as a token of "".
            $table->text('telegram_token')->nullable();
            $table->string('telegram_chat_id')->nullable();

            // How many dumps to send per day. The schedule is DERIVED from this —
            // the package turns it into a cron expression — because "4" is a
            // decision an admin can make and "17 */6 * * *" is not.
            // The times of day to send at, as ["02:30", "19:00", "20:00"].
            //
            // Explicit times rather than a count: a clinic knows when it is quiet,
            // and "4 times a day" spread evenly drops a dump into the middle of
            // the morning. The schedule is still DERIVED -- the package turns
            // these into cron expressions -- because "7:00 pm" is a decision an
            // admin can make and "0 19 * * *" is not.
            $table->json('times')->nullable();

            // Password for the .sql.zip. Without it a dump sitting in a Telegram
            // chat is a plaintext copy of the database to everyone in that chat.
            $table->text('zip_password')->nullable();

            // How many backup messages to leave in the chat. 0 = keep everything,
            // which is the safe default: pruning deletes from a chat the package
            // does not own, so it happens only when asked for explicitly.
            $table->unsignedSmallInteger('keep_last')->nullable();

            $table->boolean('is_enabled')->nullable();
            $table->timestamps();
        });

        // Every document the package has sent, so it knows which ones it may
        // delete later. Telegram has no "list my messages" API — a message id not
        // recorded here can never be pruned, so this is the only record.
        Schema::create('dynamic_ui_backup_messages', function (Blueprint $table) {
            $table->id();
            $table->string('chat_id');
            $table->string('message_id');
            $table->unsignedBigInteger('bytes')->nullable();
            $table->timestamps();

            // Pruning reads "the oldest beyond keep_last, for this chat".
            $table->index(['chat_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dynamic_ui_backup_messages');
        Schema::dropIfExists('dynamic_ui_backup_settings');
    }
};
