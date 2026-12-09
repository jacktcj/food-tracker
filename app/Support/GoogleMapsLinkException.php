<?php

namespace App\Support;

use RuntimeException;

/**
 * A Google Maps link that can't be used. The message is shown to the user.
 */
class GoogleMapsLinkException extends RuntimeException
{
}
