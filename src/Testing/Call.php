<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Testing;

use SavageSoftware\Help\Http\Request;

/**
 * A request to FakeHelp, as its handlers get it.
 *
 * @internal
 */
final class Call
{
    /**
     * @param string       $l      the language of the request
     * @param string       $member the id of the member signed in; '' for a visitor
     * @param string       $token  the member's session
     * @param list<string> $args   the parts of the path, decoded
     */
    public function __construct(
        public readonly Request $request,
        public readonly string $l,
        public readonly string $member,
        public readonly string $token,
        public readonly array $args,
    ) {
    }
}
