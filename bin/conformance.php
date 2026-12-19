#!/usr/bin/env php
<?php

declare(strict_types=1);

// The conformance scenario of the clients of the Help API: the Go, JS and
// PHP clients run the same steps against the same Help, and print the same
// JSON object (the end-to-end test in toolbox-dev compares them).
//
//     HELP_API=http://localhost:9960/api/v1 HELP_KEY=help_sk_… \
//     HELP_SESSION=… HELP_TITLE='Conformance php: a question' php bin/conformance.php
//
// It prints one JSON object on stdout, and exits 1 with the reason on
// stderr when a step does not go as it should.

namespace SavageSoftware\Help\Conformance;

use RuntimeException;
use SavageSoftware\Help\Client;
use SavageSoftware\Help\ErrorCode;
use SavageSoftware\Help\Exception\ApiException;
use SavageSoftware\Help\Exception\HelpException;
use SavageSoftware\Help\ListQuery;
use SavageSoftware\Help\NewQuestion;
use SavageSoftware\Help\QuestionQuery;

/**
 * The scenario, with $client, $wrong (a client of the same Help with the key
 * help_sk_wrong), the $session of a member, and the $title of the question
 * this run asks. What it found, in the order the clients print it.
 *
 * @return array{client: string, site: string, solved: string, accepted: bool, private: bool, mine: bool, hidden: string, invalid: string, bad_key: string}
 *
 * @throws RuntimeException when a step does not go as it should
 * @throws HelpException    when a call fails that should not
 */
function run(Client $client, Client $wrong, string $session, string $title): array
{
    $client = $client->withSession(null);

    // (a) The Help, in Italian.
    $site = $client->site('it');

    // (b) The solved questions, in Italian: the first, not counted as a view.
    $solved = $client->questions(new ListQuery(sort: ListQuery::SOLVED), language: 'it')->questions;
    if ($solved === []) {
        throw new RuntimeException('questions: no solved question');
    }

    $question = $client->question($solved[0]->number, new QuestionQuery(noCount: true), language: 'it');
    if ($question->replies === []) {
        throw new RuntimeException(sprintf('question %d: solved without answers', $question->number));
    }

    // (c) The member asks a question.
    $asked = $client->ask(new NewQuestion(title: $title, body: 'Conformance php'), $session);

    // (d) It is among the member's own.
    $mine = $client->questions(new ListQuery(mine: true), $session)->find($asked->number) !== null;

    // (e) Without the session it is not there.
    $hidden = '';
    try {
        $client->question($asked->number, new QuestionQuery(noCount: true));

        throw new RuntimeException(sprintf('question %d: a private question was there without its session', $asked->number));
    } catch (ApiException $e) {
        if (!$e->is(ErrorCode::NOT_FOUND)) {
            throw new RuntimeException(sprintf('question %d without the session: %s (%d) %s, not not_found', $asked->number, $e->error, $e->status, $e->getMessage()), 0, $e);
        }

        $hidden = $e->error;
    }

    // (f) A title too short, in Italian: invalid.
    $invalid = '';
    try {
        $client->ask(new NewQuestion(title: 'Corta', body: ''), $session, 'it');

        throw new RuntimeException('ask: a question titled "Corta" was asked');
    } catch (ApiException $e) {
        if (!$e->is(ErrorCode::INVALID)) {
            throw new RuntimeException(sprintf('ask "Corta": %s (%d) %s, not invalid', $e->error, $e->status, $e->getMessage()), 0, $e);
        }

        $invalid = $e->getMessage();
    }

    // (g) A wrong key.
    $badKey = '';
    try {
        $wrong->site();

        throw new RuntimeException('site: the key help_sk_wrong was taken');
    } catch (ApiException $e) {
        $badKey = $e->error;
    }

    return [
        'client' => 'php',
        'site' => $site->name,
        'solved' => $question->ref,
        'accepted' => $question->replies[0]->accepted,
        'private' => !$asked->public,
        'mine' => $mine,
        'hidden' => $hidden,
        'invalid' => $invalid,
        'bad_key' => $badKey,
    ];
}

/**
 * An environment variable that must be set.
 */
function env(string $name): string
{
    $value = getenv($name);
    if (!is_string($value) || trim($value) === '') {
        throw new RuntimeException(sprintf('%s is not set', $name));
    }

    return trim($value);
}

// Run as a script, not when a test includes the file for run().
if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && is_string($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $autoload = null;
    foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../autoload.php'] as $candidate) {
        if (is_file($candidate)) {
            $autoload = $candidate;
            break;
        }
    }

    if ($autoload === null) {
        fwrite(STDERR, "conformance: no vendor/autoload.php; run composer install\n");
        exit(1);
    }

    require $autoload;

    try {
        $key = env('HELP_KEY');
        $api = env('HELP_API');
        $client = new Client($key, $api, userAgent: 'conformance');
        $out = run($client, new Client('help_sk_wrong', $api, userAgent: 'conformance'), env('HELP_SESSION'), env('HELP_TITLE'));
        echo json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    } catch (ApiException $e) {
        fwrite(STDERR, sprintf("conformance (php): the API answered %d %s: %s\n", $e->status, $e->error !== '' ? $e->error : '-', $e->getMessage()));
        exit(1);
    } catch (\Throwable $e) {
        fwrite(STDERR, sprintf("conformance (php): %s: %s\n", get_class($e), $e->getMessage()));
        exit(1);
    }
}
