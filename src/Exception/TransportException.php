<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Exception;

use RuntimeException;

/**
 * No answer from Help: the network, a time-out, or an answer too big to
 * take. The message never holds the key or the session of a member.
 */
final class TransportException extends RuntimeException implements HelpException
{
}
