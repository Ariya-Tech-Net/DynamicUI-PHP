<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\Http\Controllers\Tickets\AgentTicketController;
use AriyaTech\DynamicUI\Http\Controllers\Tickets\OwnerTicketController;
use AriyaTech\DynamicUI\Http\Controllers\VoiceTranscriptionController;
use AriyaTech\DynamicUI\Http\Middleware\ResolveTicketPortal;
use Illuminate\Support\Facades\Route;

/**
 * Mounts one route group per configured portal. Called by the service provider
 * when `dynamic-ui.tickets.enabled` is on; a host that wants the routes somewhere
 * unusual can turn that off and call {@see portal()} from its own route file.
 *
 * Owner portal  ({prefix} = e.g. customer/tickets, names = {as}.*)
 *   GET    {prefix}/meta               meta
 *   GET    {prefix}                    index      ?status=active|open|…
 *   POST   {prefix}                    store      {subject, body, category?, priority?, related_type?, related_id?}
 *   POST   {prefix}/transcribe         transcribe {audio, language}
 *   GET    {prefix}/{ticket}           show
 *   POST   {prefix}/{ticket}/reply     reply      {body}
 *   POST   {prefix}/{ticket}/close     close
 *   POST   {prefix}/{ticket}/rating    rate       {rating: 1–5, comment?} (tickets.csat)
 *
 * Agent portal
 *   GET    {prefix}/meta               meta
 *   GET    {prefix}/table-data         table-data
 *   GET    {prefix}                    index      (§4 table filters)
 *   POST   {prefix}/inline             inline     {id, column, value}
 *   POST   {prefix}/transcribe         transcribe
 *   GET    {prefix}/{ticket}           show
 *   POST   {prefix}/{ticket}/reply     reply      {body, internal?}
 *   POST   {prefix}/{ticket}/update    update     {status?, priority?, category?, assignee?}
 *   DELETE {prefix}/{ticket}           destroy
 *
 * Static segments are declared before `{ticket}`, which is constrained to a UUID
 * besides, so `meta` can never be read as a ticket id.
 */
final class TicketRoutes
{
    public static function register(): void
    {
        foreach (TicketPortal::all() as $portal)
        {
            self::portal($portal);
        }
    }

    public static function portal(TicketPortal $portal): void
    {
        $controller = $portal->isAgent() ? AgentTicketController::class : OwnerTicketController::class;

        Route::domain(config('dynamic-ui.tickets.domain') ?: null)
            ->middleware([...$portal->middleware, ResolveTicketPortal::class . ':' . $portal->key])
            ->prefix($portal->prefix)
            ->name($portal->routeName)
            ->group(function () use ($portal, $controller): void
            {
                Route::get('meta', [$controller, 'meta'])->name('meta');

                Route::post('transcribe', VoiceTranscriptionController::class)
                    ->middleware(self::throttle())
                    ->name('transcribe');

                if ($portal->isAgent())
                {
                    Route::get('table-data', [$controller, 'tableData'])->name('table-data');
                    Route::post('inline', [$controller, 'inline'])->name('inline');
                }

                Route::get('/', [$controller, 'index'])->name('index');

                if ($portal->isOwner())
                {
                    Route::post('/', [$controller, 'store'])->name('store');
                }

                Route::get('{ticket}', [$controller, 'show'])->whereUuid('ticket')->name('show');
                Route::post('{ticket}/reply', [$controller, 'reply'])->whereUuid('ticket')->name('reply');

                if ($portal->isOwner())
                {
                    Route::post('{ticket}/close', [$controller, 'close'])->whereUuid('ticket')->name('close');
                    // Always mounted; answers 404 while `tickets.csat` is off.
                    Route::post('{ticket}/rating', [$controller, 'rate'])->whereUuid('ticket')
                        ->middleware('throttle:10,1')->name('rate');
                }
                else
                {
                    Route::post('{ticket}/update', [$controller, 'update'])->whereUuid('ticket')->name('update');
                    Route::delete('{ticket}', [$controller, 'destroy'])->whereUuid('ticket')->name('destroy');
                }
            });
    }

    /** `throttle:N,M` from `dynamic-ui.voice.throttle`; empty → none. */
    public static function throttle(): array
    {
        $throttle = config('dynamic-ui.voice.throttle', '20,1');

        return is_string($throttle) && $throttle !== '' ? ["throttle:{$throttle}"] : [];
    }
}
