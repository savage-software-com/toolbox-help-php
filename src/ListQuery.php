<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

/**
 * Which questions Client::questions gives, in which order. Use named
 * arguments:
 *
 *     new ListQuery(sort: ListQuery::SOLVED, category: 'reparatie', page: 2)
 */
final class ListQuery
{
    /** The newest first; the default. */
    public const NEW = 'new';
    /** The most asked and answered first. */
    public const POPULAR = 'popular';
    /** Only those without an answer, the newest first. */
    public const UNANSWERED = 'unanswered';
    /** Only those with an answer that is the answer, the last active first. */
    public const SOLVED = 'solved';

    /**
     * @param string $sort     a constant of this class; '' for new
     * @param string $query    words the title or text has; '' for all
     * @param string $category a category's slug; '' for all
     * @param string $tag      a tag's slug; '' for all
     * @param int    $page     from 1; 0 for the first
     * @param bool   $mine     only the member's own questions: needs a session
     */
    public function __construct(
        public readonly string $sort = '',
        public readonly string $query = '',
        public readonly string $category = '',
        public readonly string $tag = '',
        public readonly int $page = 0,
        public readonly bool $mine = false,
    ) {
    }

    /**
     * A copy with other values; the others stay.
     */
    public function with(
        ?string $sort = null,
        ?string $query = null,
        ?string $category = null,
        ?string $tag = null,
        ?int $page = null,
        ?bool $mine = null,
    ): self {
        return new self(
            $sort ?? $this->sort,
            $query ?? $this->query,
            $category ?? $this->category,
            $tag ?? $this->tag,
            $page ?? $this->page,
            $mine ?? $this->mine,
        );
    }
}
