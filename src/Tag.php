<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * A tag of a question.
 */
final class Tag implements JsonSerializable
{
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Tag');

        return new self(slug: $f->string('slug'), name: $f->string('name'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['slug' => $this->slug, 'name' => $this->name];
    }
}
