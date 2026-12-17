<?php

namespace App\Support;

/** Thrown when someone checks out before they have worked the required time and has not confirmed. */
class EarlyCheckout extends \RuntimeException
{
    public function __construct(public string $from)
    {
        parent::__construct("You can leave from {$from}.");
    }
}
