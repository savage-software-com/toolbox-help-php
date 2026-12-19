<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * A category or a tag of the team's Help.
 */
final class Label implements JsonSerializable
{
    /**
     * @param string $slug      for ListQuery and NewQuestion
     * @param int    $questions how many questions have it; 0 where the answer does not count them
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly int $questions = 0,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Label');

        return new self(slug: $f->string('slug'), name: $f->string('name'), questions: $f->int('questions', false));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(['slug' => $this->slug, 'name' => $this->name], ['questions' => $this->questions]);
    }
}
