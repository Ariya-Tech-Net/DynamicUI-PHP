<?php

namespace AriyaTech\DynamicUI\Support\Encryption;

use RuntimeException;

/** An encrypted payload that is malformed, tampered with, or sealed under another key. */
class PayloadDecryptionException extends RuntimeException
{
}
