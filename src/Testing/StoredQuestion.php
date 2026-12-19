<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Testing;

use DateTimeImmutable;

/**
 * A question as FakeHelp keeps it.
 *
 * @internal
 */
final class StoredQuestion
{
    /** @var string|null the id of the accepted answer */
    public ?string $accepted = null;

    public int $views = 0;

    public DateTimeImmutable $activity;

    /** @var list<string> who have the same question: members' ids */
    public array $same = [];

    /** @var list<string> who follow it: members' ids, or team */
    public array $follows;

    /**
     * @param list<string> $tags   tags' slugs
     * @param string|null  $member the id of the member who asked it; null for the team
     * @param string       $author the name of the team's asker; a member's is theirs
     */
    public function __construct(
        public string $title,
        public string $body,
        public DateTimeImmutable $created,
        public ?string $member,
        public string $author = '',
        public bool $public = true,
        public string $category = '',
        public array $tags = [],
        public bool $pinned = false,
        public string $language = 'nl',
    ) {
        $this->activity = $created;
        $this->follows = [$member ?? 'team'];
    }
}
