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
     * @param int|null              $total     the questions of all pages; null from a Help before it
     * @param int|null              $pageSize  the questions of a page; null from a Help before it
     */
    public function __construct(
        public readonly array $questions = [],
        public readonly array $pinned = [],
        public readonly int $page = 1,
        public readonly bool $more = false,
        public readonly ?int $total = null,
        public readonly ?int $pageSize = null,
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
            total: array_key_exists('total', $data) ? $f->int('total') : null,
            pageSize: array_key_exists('page_size', $data) ? $f->int('page_size') : null,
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
        $out = ['questions' => $this->questions, 'pinned' => $this->pinned, 'page' => $this->page, 'more' => $this->more];
        if ($this->total !== null) {
            $out['total'] = $this->total;
        }
        if ($this->pageSize !== null) {
            $out['page_size'] = $this->pageSize;
        }

        return $out;
    }
}
