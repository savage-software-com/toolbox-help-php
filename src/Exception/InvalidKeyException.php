<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Exception;

use InvalidArgumentException;

/**
 * The key given to the client is no key of a team: one begins with
 * help_sk_ (secret) or help_pk_ (public).
 */
final class InvalidKeyException extends InvalidArgumentException implements HelpException
{
}
