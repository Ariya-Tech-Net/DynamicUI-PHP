<?php

namespace AriyaTech\DynamicUI\Schemas\Backup;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Schemas\ResourceForm;

/**
 * The admin screen for the Telegram database backup.
 *
 * Everything here used to be env and a deploy. The three decisions an operator
 * actually makes — which bot, how often, how much history to keep — now live in
 * the panel.
 *
 * The host owns the ROUTE: it registers this against its own admin guard and
 * points `submitUrl()` at its own controller, because the package has no idea
 * what the host's admin URLs or middleware look like. See the README.
 */
class BackupSettingsForm extends ResourceForm
{
    /** Offered intervals. Only divisors of 24, so every day gets the same runs. */
    private const PER_DAY = [1, 2, 3, 4, 6, 8, 12, 24];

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

            // A select, not a number box: only divisors of 24 keep the runs evenly
            // spaced, and "5 times a day" would quietly become 4.
            SelectInput::make('per_day', trans('dynamic-ui::backup.per_day'))
                ->required(false)
                ->value((string) $settings->perDay())
                ->staticOptions(array_map(
                    fn (int $n) => new SelectInputValue(
                        value: (string) $n,
                        text: trans_choice('dynamic-ui::backup.per_day_option', $n, ['count' => $n]),
                        selectedValue: (string) $settings->perDay(),
                    ),
                    self::PER_DAY,
                )),

            // 0 = keep everything, and it is the default. Pruning deletes from a
            // chat the package does not own, so it is opt-in.
            DynamicInput::number('keep_last', trans('dynamic-ui::backup.keep_last'))
                ->required(false)
                ->placeholder(trans('dynamic-ui::backup.keep_last_hint'))
                ->value($settings->keepLast()),
        ];
    }
}
