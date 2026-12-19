<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * A page of questions (Client::questions).
 */
final class QuestionList implements JsonSerializable
{
    /**
     * @param list<QuestionSummary> $questions 20 at most
     * @param list<QuestionSummary> $pinned    the pinned questions, apart: only on the first page of
     *                                         new without a search or filter; they are not in $questions then
     * @param int                   $page      from 1
     * @param bool                  $more      there is a next page
     */
    public function __construct(
        public readonly array $questions = [],
        public readonly array $pinned = [],
        public readonly int $page = 1,
        public readonly bool $more = false,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'QuestionList');

        return new self(
            questions: array_map(static fn (array $q): QuestionSummary => QuestionSummary::fromArray($q), $f->objects('questions')),
            pinned: array_map(static fn (array $q): QuestionSummary => QuestionSummary::fromArray($q), $f->objects('pinned')),
            page: $f->int('page'),
            more: $f->bool('more'),
        );
    }

    /**
     * The question with $number on this page, pinned or not, or null.
     */
    public function find(int $number): ?QuestionSummary
    {
        foreach ([...$this->pinned, ...$this->questions] as $question) {
            if ($question->number === $number) {
                return $question;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['questions' => $this->questions, 'pinned' => $this->pinned, 'page' => $this->page, 'more' => $this->more];
    }
}
