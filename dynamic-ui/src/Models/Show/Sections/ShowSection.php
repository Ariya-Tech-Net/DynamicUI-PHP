<?php

namespace AriyaTech\DynamicUI\Models\Show\Sections;

use Illuminate\Contracts\Support\Arrayable;

/**
 * Marker for the section variants a {@see \AriyaTech\DynamicUI\Models\Show\ShowTab}
 * can hold — {@see KeyValueSection}, {@see ListSection}, {@see TableSection}.
 * Each serializes to an array tagged with a `type` discriminator.
 */
interface ShowSection extends Arrayable {
}
