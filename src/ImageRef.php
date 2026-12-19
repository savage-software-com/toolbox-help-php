<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * An image in the text of a question (Question::$images).
 */
final class ImageRef implements JsonSerializable
{
    /**
     * @param string $url its signed address, for an <img>: it works a day (an hour or two for a
     *                    private question's); ask the question again for a new one
     */
    public function __construct(
        public readonly string $id,
        public readonly string $url,
        public readonly int $width,
        public readonly int $height,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'ImageRef');

        return new self(id: $f->string('id'), url: $f->string('url'), width: $f->int('width'), height: $f->int('height'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'url' => $this->url, 'width' => $this->width, 'height' => $this->height];
    }
}
