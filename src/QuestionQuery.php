<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

/**
 * How Client::question gives a question.
 */
final class QuestionQuery
{
    /** The accepted answer first, then the most helpful; the default. */
    public const BEST = 'best';
    /** The accepted answer first, then the newest. */
    public const NEWEST = 'newest';

    /**
     * @param string $answers BEST or NEWEST; '' for best
     * @param bool   $noCount do not count this as a view, such as for a page a server renders again
     */
    public function __construct(
        public readonly string $answers = '',
        public readonly bool $noCount = false,
    ) {
    }
}
