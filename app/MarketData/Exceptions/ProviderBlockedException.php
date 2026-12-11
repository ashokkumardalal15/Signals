<?php

namespace App\MarketData\Exceptions;

/** The source refused us (HTTP 401/403, bot wall, redirect to an HTML page). */
class ProviderBlockedException extends ProviderException
{
}
