<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Testing;

use DateTimeImmutable;

/**
 * An answer as FakeHelp keeps it.
 *
 * @internal
 */
final class StoredAnswer
{
    /**
     * @param string|null  $member  the id of the member who wrote it; null for the team
     * @param string       $author  the name of the team's writer; a member's is theirs
     * @param list<string> $helpful who marked it as helpful: members' ids
     */
    public function __construct(
        public int $number,
        public string $body,
        public ?string $member,
        public string $author,
        public DateTimeImmutable $created,
        public array $helpful = [],
    ) {
    }
}
