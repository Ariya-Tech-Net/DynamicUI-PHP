<?php

namespace AriyaTech\DynamicUI\Schemas\Backup;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Schemas\ResourceForm;

/**
 * The admin screen for the Telegram database backup.
 *
 * Everything here used to be env and a deploy. The decisions an operator
 * actually makes — which bot, when, how much history to keep, and whether the
 * archive is encrypted — now live in the panel.
 *
 * The host owns the ROUTE: it registers this against its own admin guard and
 * points `submitUrl()` at its own controller, because the package has no idea
 * what the host's admin URLs or middleware look like. See the README.
 */
class BackupSettingsForm extends ResourceForm
{
    public function __construct(private readonly string $submitUrl, private readonly ?string $redirectTo = null)
    {
    }

    protected function submitUrl(mixed $model): string
    {
        return $this->submitUrl;
    }

    protected function redirectTo(mixed $model): string|array|null
    {
        return $this->redirectTo;
    }

    protected function method(mixed $model): FormMethods
    {
        return FormMethods::Put;
    }

    protected function createTitle(): ?string
    {
        return trans('dynamic-ui::backup.title');
    }

    protected function editTitle(mixed $model): ?string
    {
        return trans('dynamic-ui::backup.title');
    }

    /** @param BackupSetting|null $model */
    protected function fields(mixed $model): array
    {
        $settings = $model instanceof BackupSetting ? $model : BackupSetting::current();

        return [
            DynamicInput::boolean('is_enabled', trans('dynamic-ui::backup.is_enabled'))
                ->required(false)
                ->value($settings->enabled()),

            /*
             * A secret, so it is never echoed back.
             *
             * The stored token is deliberately NOT sent to the browser: this form
             * is rendered for anyone with settings access, and a bot token in a
             * response body is a bot token in a log, a proxy cache and a screen
             * share. Blank means "leave it as it is" -- which is also why the
             * model reads a blank as unset rather than as a token of "".
             */
            DynamicInput::text('telegram_token', trans('dynamic-ui::backup.telegram_token'))
                ->required(false)
                ->placeholder(
                    $settings->token()
                        ? trans('dynamic-ui::backup.token_set')
                        : trans('dynamic-ui::backup.token_unset'),
                ),

            DynamicInput::text('telegram_chat_id', trans('dynamic-ui::backup.telegram_chat_id'))
                ->required(false)
                ->value($settings->chatId()),

            /*
             * The zip password. A secret, so the same rules as the token: never
             * echoed back, blank keeps the stored one, "-" clears it.
             *
             * Without one, a dump sitting in a Telegram chat is a plaintext copy
             * of the database to everyone in that chat -- including anyone added
             * to it later.
             */
            DynamicInput::text('zip_password', trans('dynamic-ui::backup.zip_password'))
                ->required(false)
                ->placeholder(
                    $settings->zipPassword()
                        ? trans('dynamic-ui::backup.password_set')
                        : trans('dynamic-ui::backup.password_unset'),
                ),

            /*
             * The times of day, as a list the admin adds rows to.
             *
             * A list rather than "how many times a day": a clinic knows when it
             * is quiet, and an evenly-spread count drops a dump into the middle
             * of the morning. "2:30 am", "7:00 pm" and "8pm" all parse.
             */
            DynamicInput::list('times', trans('dynamic-ui::backup.times'))
                ->required(false)
                ->placeholder(trans('dynamic-ui::backup.times_hint'))
                ->value($settings->sendTimes()),

            // 0 = keep everything, and it is the default. Pruning deletes from a
            // chat the package does not own, so it is opt-in.
            DynamicInput::number('keep_last', trans('dynamic-ui::backup.keep_last'))
                ->required(false)
                ->placeholder(trans('dynamic-ui::backup.keep_last_hint'))
                ->value($settings->keepLast()),
        ];
    }
}
