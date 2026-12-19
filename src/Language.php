<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

/**
 * The languages of the API: of its messages, and of a question.
 */
final class Language
{
    public const DUTCH = 'nl';
    public const ENGLISH = 'en';
    public const ITALIAN = 'it';

    /** All of them. */
    public const ALL = [self::DUTCH, self::ENGLISH, self::ITALIAN];

    private function __construct()
    {
    }
}
