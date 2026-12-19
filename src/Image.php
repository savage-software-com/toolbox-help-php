<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * An image sent for a question or an answer (Client::uploadImage). Put its
 * Markdown in the text; until that text is sent, only the member sees it.
 */
final class Image implements JsonSerializable
{
    /**
     * @param string $url      its signed address, for a preview
     * @param string $markdown ![name](image:id), for the text
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $url,
        public readonly string $markdown,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Image');

        return new self(id: $f->string('id'), name: $f->string('name'), url: $f->string('url'), markdown: $f->string('markdown'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'url' => $this->url, 'markdown' => $this->markdown];
    }
}
