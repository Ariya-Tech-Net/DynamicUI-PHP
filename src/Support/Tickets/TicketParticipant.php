<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * How a person on a ticket — owner, agent, message author — is named and labelled,
 * whatever model they are. Kept in one place because every resource needs it and
 * the package cannot know the host's column names.
 */
final class TicketParticipant
{
    /**
     * Display name: the model's own `ticketDisplayName()`, else `name`, else first +
     * last name, else email, else "#id". Never null for an existing model, so the UI
     * never shows a blank author.
     */
    public static function name(?Model $model): ?string
    {
        if (! $model)
        {
            return null;
        }

        if (method_exists($model, 'ticketDisplayName'))
        {
            $name = $model->ticketDisplayName();
            if (is_string($name) && $name !== '')
            {
                return $name;
            }
        }

        $full = trim(implode(' ', array_filter([$model->getAttribute('first_name'), $model->getAttribute('last_name')])));

        foreach ([$model->getAttribute('name'), $full, $model->getAttribute('email')] as $candidate)
        {
            if (is_string($candidate) && trim($candidate) !== '')
            {
                return $candidate;
            }
        }

        return '#' . $model->getKey();
    }

    /** An avatar URL when the model exposes one (`avatar_url`, e.g. via HasAvatar). */
    public static function avatar(?Model $model): ?string
    {
        $url = $model?->getAttribute('avatar_url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Snake-cased kind of a model or morph type — "customer", "driver", "admin".
     * Resolves a morph-map alias back to its class first, so `customer` and
     * `Modules\Customer\Models\Customer` give the same answer.
     */
    public static function kind(Model|string|null $type): ?string
    {
        if ($type === null || $type === '')
        {
            return null;
        }

        $class = $type instanceof Model ? $type::class : (Relation::getMorphedModel($type) ?? $type);

        return Str::snake(class_basename($class));
    }

    /** Localized label for a kind ("Customer" / "عميل"), headline fallback. */
    public static function kindLabel(Model|string|null $type): ?string
    {
        $kind = self::kind($type);
        if (! $kind)
        {
            return null;
        }

        $key = "dynamic-ui::tickets.owners.{$kind}";
        $label = trans($key);

        return is_string($label) && $label !== $key ? $label : Str::headline($kind);
    }

    /** `{kind, kind_label, id, name, avatar}` — the participant block every resource sends. */
    public static function describe(?Model $model, Model|string|null $type = null, mixed $id = null): ?array
    {
        $type ??= $model?->getMorphClass();

        if (! $model && ! $type)
        {
            return null;
        }

        return [
            // `role` is the pre-package key otlub's apps read ("customer" | "driver" |
            // "admin"); kept so a mobile build already in the field still renders.
            'role'       => self::kind($type),
            'kind'       => self::kind($type),
            'kind_label' => self::kindLabel($type),
            'id'         => $model?->getKey() ?? $id,
            'name'       => self::name($model),
            'avatar'     => self::avatar($model),
        ];
    }
}
