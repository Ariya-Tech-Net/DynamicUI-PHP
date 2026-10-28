<?php

namespace AriyaTech\DynamicUI\Support\Voice;

use RuntimeException;

/** The speech service refused or failed. The message is safe to log, not to show. */
class TranscriptionFailed extends RuntimeException
{
}
