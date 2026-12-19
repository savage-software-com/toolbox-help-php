<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Exception;

use LogicException;

/**
 * A call that needs a member signed in, made without a session: nothing
 * was sent. Give the session of Client::signIn to the call, or use
 * Client::withSession.
 */
final class NoSessionException extends LogicException implements HelpException
{
}
