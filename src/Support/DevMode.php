<?php

namespace AriyaTech\DynamicUI\Support;

/**
 * When the `dev-mode` header is present the serialized payload strips away
 * all structural / UI metadata and returns only the fields' name, value and
 * type — enough to read in Postman without wading through the full schema.
 */
class DevMode {

    public static function isActive(): bool
    {
        return function_exists('request') && request()?->hasHeader('dev-mode');
    }
}
