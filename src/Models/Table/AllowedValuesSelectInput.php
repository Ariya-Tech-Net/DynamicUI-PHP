<?php

namespace AriyaTech\DynamicUI\Models\Table;

class AllowedValuesSelectInput
{
    public string $type; // 'static' | 'table'

    public array|string|null $options = null;

    public ?string $search_url = null;

    /**
     * Parent inputs this (table-backed) select cascades off, e.g. a city
     * select that depends on a country select. Each entry is
     * `['input' => <other input id>, 'param' => <query param>]`: when the
     * named input changes, the frontend re-queries `search_url` sending that
     * input's current value as the given query parameter. Null/empty for a
     * standalone select.
     *
     * @var array<int, array{input: string, param: string}>|null
     */
    public ?array $depends_on = null;

    public function __construct(array $data)
    {
        $this->type = $data['type'] ?? 'static';

        $this->search_url = $data['search_url'] ?? null;
        if (isset($data['options']))
        {
            $this->options = $data['options'] ?? null;
        }

        if (isset($data['depends_on']))
        {
            $this->depends_on = $data['depends_on'] ?? null;
        }
    }

    public static function static(array $options) : self
    {
        return new self([
            'type'    => 'static',
            'options' => $options,
        ]);
    }

    public static function table(string $search_url, string $options = '') : self
    {
        return new self([
            'type'       => 'table',
            'options'    => $options,
            'search_url' => $search_url,
        ]);
    }

    /**
     * Cascade this select off another input's value (e.g. country → city).
     *
     * When the input identified by `$inputId` changes, the frontend re-queries
     * `search_url`, sending that input's current value as the `$param` query
     * parameter (defaults to `$inputId`). Call repeatedly to depend on several
     * inputs.
     */
    public function dependsOn(string $inputId, ?string $param = null) : self
    {
        $this->depends_on[] = [
            'input' => $inputId,
            'param' => $param ?? $inputId,
        ];

        return $this;
    }

    public function toArray() : array
    {
        return array_filter([
            'type'       => $this->type,
            'options'    => $this->options,
            'search_url' => $this->search_url,
            'depends_on' => $this->depends_on,
        ]);
    }
}
