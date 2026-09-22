<?php

namespace AriyaTech\DynamicUI\Models\Backup;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A backup document the package has sent to Telegram.
 *
 * Recorded because Telegram offers no way to ask "which messages did I send?".
 * A message id that is not written down here can never be deleted again, so this
 * table is the only thing standing between "keep the last 3 backups" and a chat
 * that grows forever.
 */
class BackupMessage extends Model
{
    protected $table = 'dynamic_ui_backup_messages';

    protected $fillable = [
        'chat_id',
        'message_id',
        'bytes',
    ];

    /**
     * The messages that fall outside `keepLast` for this chat, oldest first.
     *
     * `$keepLast <= 0` means keep everything and returns nothing to delete — the
     * caller does not have to special-case "off", and an accidental 0 prunes
     * nothing rather than everything.
     *
     * Scoped by chat: pointing backups at a different chat must not make the
     * package try to delete messages it left in the old one, where its bot may no
     * longer even be a member.
     *
     * @return Collection<int, self>
     */
    public static function prunable(string $chatId, int $keepLast): Collection
    {
        if ($keepLast <= 0)
        {
            return new Collection();
        }

        $keepIds = self::query()
            ->where('chat_id', $chatId)
            ->orderByDesc('id')
            ->limit($keepLast)
            ->pluck('id');

        return self::query()
            ->where('chat_id', $chatId)
            ->whereNotIn('id', $keepIds)
            ->orderBy('id')
            ->get();
    }
}
