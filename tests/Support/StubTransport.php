<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Tests\Support;

use Closure;
use SavageSoftware\Help\Http\Request;
use SavageSoftware\Help\Http\Response;
use SavageSoftware\Help\Http\Transport;

/**
 * A transport that answers with a function, and keeps the requests.
 */
final class StubTransport implements Transport
{
    /** @var list<Request> */
    public array $requests = [];

    /**
     * @param Closure(Request): Response $answer
     */
    public function __construct(private readonly Closure $answer)
    {
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;

        return ($this->answer)($request);
    }

    /**
     * The last request sent.
     */
    public function last(): Request
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('no request was sent');
        }

        return $last;
    }
}
