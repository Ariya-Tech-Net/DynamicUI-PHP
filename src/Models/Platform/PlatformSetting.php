<?php

namespace AriyaTech\DynamicUI\Models\Platform;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of the platform settings screen (key → value).
 *
 * Read and write through {@see \AriyaTech\DynamicUI\Support\PlatformSettings},
 * not this model: that is what caches the map and keeps the cache fresh.
 */
class PlatformSetting extends Model
{
    protected $table = 'dynamic_ui_platform_settings';

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'json'];
}
