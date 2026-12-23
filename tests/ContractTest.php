<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use SavageSoftware\Help\Client;
use SavageSoftware\Help\ErrorCode;
use SavageSoftware\Help\Exception\ApiException;
use SavageSoftware\Help\Http\Response;
use SavageSoftware\Help\Language;
use SavageSoftware\Help\ListQuery;
use SavageSoftware\Help\QuestionQuery;
use SavageSoftware\Help\Tests\Support\Contract;

/**
 * The classes and methods of the client follow the contract, openapi.json.
 */
final class ContractTest extends TestCase
{
    /** Bodies of a field or two, which the client builds or reads in place. */
    private const INLINE = ['NewAnswer', 'Toggled', 'Accept', 'Report', 'CodeRequest', 'Accepted', 'SessionRequest', 'MemberUpdate'];

    /** Schemas whose class has another name. */
    private const CLASSES = ['NewAnswerResult' => 'AnswerResult'];

    /** The client's method for each operation of the contract. */
    private const METHODS = [
        'getSite' => 'site',
        'listQuestions' => 'questions',
        'askQuestion' => 'ask',
        'getQuestion' => 'question',
        'answerQuestion' => 'answer',
        'toggleSameQuestion' => 'toggleSame',
        'toggleFollow' => 'toggleFollow',
        'acceptAnswer' => 'accept',
        'report' => 'report',
        'toggleHelpful' => 'toggleHelpful',
        'requestCode' => 'requestCode',
        'createSession' => 'signIn',
        'endSession' => 'signOut',
        'getMe' => 'me',
        'updateMe' => 'setName',
        'uploadImage' => 'uploadImage',
    ];

    /** Operations a client does not call: an image is shown at the address Help gave. */
    private const NOT_CALLED = ['getImage'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function schemas(): iterable
    {
        foreach (array_keys(Contract::load()->schemas()) as $name) {
            if ($name !== 'Problem' && !in_array($name, self::INLINE, true)) {
                yield $name => [$name];
            }
        }
    }

    /**
     * @return class-string
     */
    private static function classOf(string $schema): string
    {
        $class = 'SavageSoftware\\Help\\' . (self::CLASSES[$schema] ?? $schema);
        self::assertTrue(class_exists($class), sprintf('the schema %s has no class %s', $schema, $class));

        return $class;
    }

    private static function snake(string $property): string
    {
        return strtolower((string) preg_replace('/[A-Z]/', '_$0', $property));
    }

    /**
     * The operations a client calls.
     *
     * @return list<array{method: string, path: string, id: string, operation: array<array-key, mixed>}>
     */
    private static function operations(): array
    {
        return array_values(array_filter(Contract::load()->operations(), static fn (array $o): bool => !in_array($o['id'], self::NOT_CALLED, true)));
    }

    /**
     * The parameters of an operation, by name.
     *
     * @param array<array-key, mixed> $operation
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function parameters(array $operation): array
    {
        $out = [];
        foreach (is_array($operation['parameters'] ?? null) ? $operation['parameters'] : [] as $parameter) {
            if (is_array($parameter) && is_string($parameter['name'] ?? null)) {
                $out[$parameter['name']] = $parameter;
            }
        }

        return $out;
    }

    /**
     * The class of a schema has its fields: no more, no less.
     */
    #[DataProvider('schemas')]
    public function testTheClassHasTheFieldsOfItsSchema(string $schema): void
    {
        $class = new ReflectionClass(self::classOf($schema));

        $fields = array_map(
            static fn (ReflectionProperty $p): string => self::snake($p->getName()),
            $class->getProperties(ReflectionProperty::IS_PUBLIC),
        );

        $properties = Contract::load()->schemas()[$schema]['properties'] ?? null;
        self::assertIsArray($properties);
        $properties = array_keys($properties);

        sort($fields);
        sort($properties);
        self::assertSame($properties, $fields, sprintf('%s and the contract\'s %s', $class->getShortName(), $schema));

        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            self::assertTrue($property->isReadOnly(), sprintf('%s::$%s is readonly', $class->getShortName(), $property->getName()));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function samples(): iterable
    {
        foreach (self::schemas() as $name => [$schema]) {
            foreach (['full', 'required', 'zero'] as $mode) {
                yield $name . ' ' . $mode => [$schema, $mode];
            }
        }
    }

    /**
     * A value of the schema read with fromArray() is written by
     * jsonSerialize() as it was, and holds to the contract: every field,
     * with its type, required or not.
     */
    #[DataProvider('samples')]
    public function testTheClassReadsAndWritesItsSchema(string $schema, string $mode): void
    {
        $contract = Contract::load();
        $class = self::classOf($schema);
        $sample = $contract->sample(['$ref' => '#/components/schemas/' . $schema], $mode);
        self::assertIsArray($sample);

        if ($mode !== 'zero') {
            // A PHP array cannot say "empty object", so only the samples
            // without empty maps are checked themselves.
            self::assertSame([], $contract->validate(['$ref' => '#/components/schemas/' . $schema], json_decode((string) json_encode($sample)), '$'), 'the sample');
        }

        $read = [$class, 'fromArray'];
        self::assertIsCallable($read);
        $value = $read($sample);
        self::assertInstanceOf($class, $value);
        self::assertInstanceOf(\JsonSerializable::class, $value);

        $json = json_encode($value, JSON_THROW_ON_ERROR);

        self::assertSame([], $contract->validate(['$ref' => '#/components/schemas/' . $schema], json_decode($json), '$'), $json);
        self::assertSame(self::sorted($sample), self::sorted(json_decode($json, true)));
    }

    private static function sorted(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /**
     * The contract's Problem is ApiException: its error, message and fields.
     */
    public function testTheProblemIsTheApiException(): void
    {
        $contract = Contract::load();
        $schema = $contract->schemas()['Problem'];
        $properties = array_keys(is_array($schema['properties'] ?? null) ? $schema['properties'] : []);
        sort($properties);
        self::assertSame(['error', 'fields', 'message'], $properties);

        $sample = $contract->sample($schema, 'full');
        self::assertIsArray($sample);
        self::assertSame([], $contract->validate($schema, json_decode((string) json_encode($sample)), '$'), 'the sample');

        $sample['error'] = 'not_found';
        $e = ApiException::fromResponse(new Response(404, ['Content-Type' => 'application/json', 'Retry-After' => '5'], (string) json_encode($sample)));

        self::assertSame(404, $e->status);
        self::assertSame(404, $e->getCode());
        self::assertSame(ErrorCode::NOT_FOUND, $e->errorCode);
        self::assertSame('not_found', $e->error);
        self::assertSame($sample['message'], $e->getMessage());
        self::assertSame($sample['fields'], $e->fields);
        self::assertSame(5, $e->retryAfter);
    }

    /**
     * ErrorCode has every error of the contract, and no other.
     */
    public function testTheErrorCodesAreTheContracts(): void
    {
        $properties = Contract::load()->schemas()['Problem']['properties'] ?? null;
        self::assertIsArray($properties);
        self::assertIsArray($properties['error'] ?? null);

        self::assertSame($properties['error']['enum'] ?? null, array_map(static fn (ErrorCode $c): string => $c->value, ErrorCode::cases()));
    }

    /**
     * Language, ListQuery and QuestionQuery have the values of the contract;
     * every operation takes lang.
     */
    public function testTheEnumsAreTheContracts(): void
    {
        $properties = Contract::load()->schemas()['QuestionSummary']['properties'] ?? null;
        self::assertIsArray($properties);
        self::assertIsArray($properties['language'] ?? null);
        // Any language of the team, such as da (HLP-105); Language::ALL are
        // the languages of the messages.
        self::assertNull($properties['language']['enum'] ?? null);
        self::assertSame('^[a-z]{2,3}$', $properties['language']['pattern'] ?? null);

        $constants = static fn (string $class): array => class_exists($class)
            ? array_values((new ReflectionClass($class))->getConstants(ReflectionClassConstant::IS_PUBLIC))
            : [];

        foreach (self::operations() as $operation) {
            $parameters = self::parameters($operation['operation']);

            self::assertIsArray($parameters['lang']['schema'] ?? null, $operation['id'] . ' takes lang');
            self::assertSame('^[a-z]{2,3}$', $parameters['lang']['schema']['pattern'] ?? null, $operation['id']);

            if ($operation['id'] === 'listQuestions') {
                self::assertIsArray($parameters['sort']['schema'] ?? null);
                self::assertSame($parameters['sort']['schema']['enum'] ?? null, $constants(ListQuery::class));
            }

            if ($operation['id'] === 'getQuestion') {
                self::assertIsArray($parameters['answers']['schema'] ?? null);
                self::assertSame($parameters['answers']['schema']['enum'] ?? null, $constants(QuestionQuery::class));
            }
        }
    }

    /**
     * Every operation of the contract has a method of the client, and every
     * public method of the client is an operation.
     */
    public function testEveryOperationHasAMethod(): void
    {
        $seen = [];
        foreach (self::operations() as $operation) {
            $name = self::METHODS[$operation['id']] ?? null;
            self::assertNotNull($name, sprintf('%s %s (%s) has no method of the client', $operation['method'], $operation['path'], $operation['id']));
            self::assertTrue(method_exists(Client::class, $name), sprintf('%s: the client has no method %s', $operation['id'], $name));
            $seen[] = $name;
        }

        self::assertCount(16, $seen);

        $public = array_map(
            static fn (ReflectionMethod $m): string => $m->getName(),
            (new ReflectionClass(Client::class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );

        $extra = array_diff($public, $seen, ['__construct', 'withLanguage', 'withSession', 'withVisitor', 'isSecret']);
        self::assertSame([], array_values($extra), 'public methods of the client that are no operation');
    }

    /**
     * Every operation takes a language, as its last argument; and the
     * session of a member, as the argument before it, when the operation
     * has the header Help-Member.
     */
    public function testEveryOperationTakesALanguageAndItsSession(): void
    {
        foreach (self::operations() as $operation) {
            $name = self::METHODS[$operation['id']];
            $parameters = (new ReflectionMethod(Client::class, $name))->getParameters();
            $names = array_map(static fn (ReflectionParameter $p): string => $p->getName(), $parameters);
            $last = end($parameters);

            self::assertNotFalse($last);
            self::assertSame('language', $last->getName(), $name);
            self::assertTrue($last->isOptional() && $last->allowsNull(), $name);

            $member = isset(self::parameters($operation['operation'])[Client::MEMBER_HEADER]);
            if (!$member) {
                self::assertNotContains('session', $names, $name . ' sends no session');

                continue;
            }

            $session = $parameters[count($parameters) - 2] ?? null;
            self::assertNotNull($session, $name);
            self::assertSame('session', $session->getName(), $name);
            self::assertTrue($session->isOptional() && $session->allowsNull(), $name);
        }
    }

    /**
     * The contract's server is the client's default address, and its
     * header of the session the client's.
     */
    public function testTheDefaultAddressIsTheContracts(): void
    {
        $servers = Contract::load()->doc()['servers'] ?? null;
        self::assertIsArray($servers);
        self::assertIsArray($servers[0] ?? null);
        self::assertSame(Client::DEFAULT_BASE_URL, $servers[0]['url'] ?? null);

        $headers = [];
        foreach (Contract::load()->operations() as $operation) {
            foreach (self::parameters($operation['operation']) as $parameter) {
                if (($parameter['in'] ?? null) === 'header' && is_string($parameter['name'] ?? null)) {
                    $headers[$parameter['name']] = true;
                }
            }
        }

        self::assertSame([Client::MEMBER_HEADER], array_keys($headers));
    }
}
