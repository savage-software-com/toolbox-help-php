<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Tests;

use PHPUnit\Framework\TestCase;
use SavageSoftware\Help\Tests\Support\Contract;

/**
 * The copy of the contract is Help's own, byte for byte, when a checkout of
 * Help is beside this one (or at HELP_OPENAPI).
 */
final class OpenApiCopyTest extends TestCase
{
    public function testTheContractIsHelps(): void
    {
        $candidates = [
            getenv('HELP_OPENAPI'),
            dirname(__DIR__, 2) . '/help/api/openapi.json',
        ];

        foreach ($candidates as $theirs) {
            if (is_string($theirs) && $theirs !== '' && is_file($theirs)) {
                self::assertFileEquals($theirs, Contract::file(), sprintf("openapi.json differs from Help's %s: copy it, and follow the change", $theirs));

                return;
            }
        }

        self::markTestSkipped('no checkout of Help beside this one: the copy of openapi.json is not compared');
    }
}
