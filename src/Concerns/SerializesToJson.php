<?php

namespace AriyaTech\DynamicUI\Concerns;

/**
 * Shared serialization for every dynamic form/table value object.
 *
 * A class that `use`s this trait only has to implement `toArray()`. The trait
 * then makes the object serialize to that same array whenever it is returned
 * from a controller (`JsonSerializable`) or passed to Laravel helpers that
 * understand `Arrayable` — so callers never have to remember to call
 * `->toArray()` themselves.
 *
 * Implement `Arrayable` and `JsonSerializable` on the class to advertise both.
 */
trait SerializesToJson {

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function toJson($options = 0): string
    {
        return json_encode($this->jsonSerialize(), $options);
    }
}
