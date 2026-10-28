<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\Contracts\TicketRelatedResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * {@see TicketRelatedResolver} backed by `dynamic-ui.tickets.related`:
 *
 *   'order' => [
 *       'model'    => Order::class,
 *       'label'    => 'reference',                    // attribute shown in the header
 *       'owned_by' => ['customer' => 'customer_id',   // owner kind => FK on the record
 *                      'driver'   => 'driver_id'],
 *       'links'    => ['admin' => '/orders/{id}/show', 'customer' => '/orders/{id}'],
 *   ],
 *
 * `owned_by` is what stops an owner linking a record that is not theirs. An owner
 * whose kind is not listed there cannot link that type at all. Leave `owned_by`
 * out only for records that are public anyway (a product, a store).
 */
class ConfigTicketRelatedResolver implements TicketRelatedResolver
{
    public function types(): array
    {
        $types = [];
        foreach ($this->config() as $type => $definition)
        {
            $key = "dynamic-ui::tickets.related.{$type}";
            $label = $definition['title'] ?? trans($key);
            $types[$type] = is_string($label) && $label !== $key ? $label : Str::headline($type);
        }

        return $types;
    }

    public function resolve(string $type, string $id, Model $owner): ?Model
    {
        $definition = $this->config()[$type] ?? null;
        $class = $definition['model'] ?? null;

        if (! is_string($class) || ! is_subclass_of($class, Model::class))
        {
            return null;
        }

        $query = $class::query()->whereKey($id);

        if (array_key_exists('owned_by', $definition))
        {
            $column = ((array) $definition['owned_by'])[TicketParticipant::kind($owner)] ?? null;

            if (! is_string($column) || $column === '')
            {
                return null;
            }

            $query->where($column, $owner->getKey());
        }

        return $query->first();
    }

    public function typeOf(Model $related): ?string
    {
        foreach ($this->config() as $type => $definition)
        {
            if (($definition['model'] ?? null) === $related::class)
            {
                return $type;
            }
        }

        return null;
    }

    public function label(Model $related): ?string
    {
        $attribute = $this->config()[$this->typeOf($related)]['label'] ?? null;
        $value = $attribute ? $related->getAttribute($attribute) : null;

        return $value !== null && $value !== '' ? (string) $value : '#' . $related->getKey();
    }

    public function url(Model $related, TicketPortal $portal): ?string
    {
        $template = $this->config()[$this->typeOf($related)]['links'][$portal->key] ?? null;

        return is_string($template) ? str_replace([':id', '{id}'], (string) $related->getKey(), $template) : null;
    }

    /** @return array<string, array> */
    private function config(): array
    {
        return array_filter((array) config('dynamic-ui.tickets.related', []), 'is_array');
    }
}
