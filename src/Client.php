<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use InvalidArgumentException;
use SavageSoftware\Help\Exception\ApiException;
use SavageSoftware\Help\Exception\HelpException;
use SavageSoftware\Help\Exception\InvalidKeyException;
use SavageSoftware\Help\Exception\NoSessionException;
use SavageSoftware\Help\Exception\TransportException;
use SavageSoftware\Help\Exception\UnexpectedResponseException;
use SavageSoftware\Help\Http\CurlTransport;
use SavageSoftware\Help\Http\Request;
use SavageSoftware\Help\Http\Response;
use SavageSoftware\Help\Http\Transport;
use SavageSoftware\Help\Internal\Fields;

/**
 * The client of the Help API, with a key of a team.
 *
 * Every call takes the language of its messages as its last argument (nl,
 * en or it); without it the client's own language, and without that Dutch.
 * A call for a member takes their session as the argument before it; without
 * it the client's own session (withSession). Every call throws an
 * ApiException when the API refuses it, and a TransportException when there
 * is no answer; both are a HelpException.
 */
final class Client
{
    /** Where the Help API lives. */
    public const DEFAULT_BASE_URL = 'https://help.savage-software.com/api/v1';

    /** The version of this client, sent in its User-Agent. */
    public const VERSION = '0.2.1';

    /** The header that carries the session of a member. */
    public const MEMBER_HEADER = 'Help-Member';

    /** The header that carries the internet address of the visitor a server asks for. */
    public const VISITOR_HEADER = 'Help-Visitor';

    /** A call that sends no session. */
    private const NO_MEMBER = 0;

    /** A call that sends the session when there is one. */
    private const MAYBE_MEMBER = 1;

    /** A call for a member: without a session it is not sent. */
    private const MEMBER = 2;

    private readonly string $key;
    private readonly string $baseUrl;
    private readonly Transport $transport;
    private readonly ?string $site;
    private readonly string $userAgent;

    /**
     * @param string         $key       a key of the team: help_sk_… on a server; help_pk_… works
     *                                  only from the team's own sites, in a browser
     * @param string         $baseUrl   another Help, such as a local one: http://localhost:9960/api/v1
     * @param Transport|null $transport how requests are sent; CurlTransport when null
     * @param string|null    $language  the language when a call does not ask for one, such as da
     * @param string|null    $userAgent the site's name, put before the client's in the User-Agent
     * @param string|null    $session   the session of a member, for the calls that do not give one
     * @param string|null    $visitor   the internet address of the visitor (withVisitor)
     *
     * @throws InvalidKeyException when $key is no key of a team
     */
    public function __construct(
        string $key,
        string $baseUrl = self::DEFAULT_BASE_URL,
        ?Transport $transport = null,
        private readonly ?string $language = null,
        ?string $userAgent = null,
        private readonly ?string $session = null,
        private readonly ?string $visitor = null,
    ) {
        $key = trim($key);
        if (preg_match('/^help_[sp]k_[\x21-\x7E]+$/', $key) !== 1) {
            throw new InvalidKeyException('Help: a key of a team begins with help_sk_ or help_pk_');
        }

        $this->key = $key;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? new CurlTransport();

        $userAgent = $userAgent === null ? '' : trim($userAgent);
        $this->site = $userAgent === '' ? null : $userAgent;
        $this->userAgent = ltrim($userAgent . ' toolbox-help-php/' . self::VERSION);
    }

    /**
     * A copy of the client whose calls are in $language when they do not ask
     * for another, such as the visitor's (any language of the team, such as da).
     */
    public function withLanguage(string $language): self
    {
        return new self($this->key, $this->baseUrl, $this->transport, $language, $this->site, $this->session, $this->visitor);
    }

    /**
     * A copy of the client whose calls are for the member of $session (from
     * signIn) when they do not give another; null for a visitor.
     */
    public function withSession(?string $session): self
    {
        return new self($this->key, $this->baseUrl, $this->transport, $this->language, $this->site, $session, $this->visitor);
    }

    /**
     * A copy of the client that says for whom its calls are: the visitor's
     * internet address, sent with a secret key only. Help then limits each
     * visitor on their own, so that one of them cannot use up the limit of
     * the whole site. Give $_SERVER['REMOTE_ADDR'], or the address the site's
     * own proxy saw, never a header a visitor can write. Something that is no
     * address is not sent.
     */
    public function withVisitor(?string $address): self
    {
        return new self($this->key, $this->baseUrl, $this->transport, $this->language, $this->site, $this->session, $address);
    }

    /**
     * Whether the client has a secret key of the team.
     */
    public function isSecret(): bool
    {
        return str_starts_with($this->key, 'help_sk_');
    }

    /**
     * The team's Help: its name, introduction, address on the team's site,
     * categories and tags.
     *
     * @throws HelpException
     */
    public function site(?string $language = null): Site
    {
        return Site::fromArray($this->json('GET', '/site', $language, self::NO_MEMBER, null));
    }

    /**
     * A page of the questions the visitor may see: the public ones, and with
     * a session the member's own private ones too. The first page of new
     * without a search or filter has the pinned questions apart.
     *
     * @throws HelpException ErrorCode::INVALID for a sort that is none; ErrorCode::SIGN_IN for
     *                       ListQuery::$mine without a session
     */
    public function questions(?ListQuery $query = null, ?string $session = null, ?string $language = null): QuestionList
    {
        $query ??= new ListQuery();

        if ($query->page < 0) {
            throw new InvalidArgumentException(sprintf('Help: page is from 1, not %d', $query->page));
        }

        $params = [];
        foreach (['sort' => $query->sort, 'q' => trim($query->query), 'category' => $query->category, 'tag' => $query->tag] as $name => $value) {
            if ($value !== '') {
                $params[$name] = $value;
            }
        }

        if ($query->page > 0) {
            $params['page'] = (string) $query->page;
        }

        if ($query->mine) {
            $params['mine'] = '1';
        }

        return QuestionList::fromArray($this->json('GET', '/questions', $language, self::MAYBE_MEMBER, $session, query: $params));
    }

    /**
     * A question with its answers, the accepted one first. A private question
     * is its asker's only: ErrorCode::NOT_FOUND for anyone else.
     *
     * @param QuestionQuery|null $query null for the best answers first, counted as a view
     *
     * @throws HelpException ErrorCode::NOT_FOUND for no such question, or one the visitor may not see
     */
    public function question(int $number, ?QuestionQuery $query = null, ?string $session = null, ?string $language = null): Question
    {
        $params = [];
        if ($query !== null && $query->answers !== '') {
            $params['answers'] = $query->answers;
        }

        if ($query !== null && $query->noCount) {
            $params['count'] = '0';
        }

        return Question::fromArray($this->json('GET', self::questionPath($number), $language, self::MAYBE_MEMBER, $session, query: $params));
    }

    /**
     * The member asks a question. It is private: only the member and the team
     * see it, until the team makes it public. It is in the language of the
     * call.
     *
     * @throws HelpException ErrorCode::INVALID with $fields: title, body, category, tags
     */
    public function ask(NewQuestion $question, ?string $session = null, ?string $language = null): QuestionSummary
    {
        return QuestionSummary::fromArray($this->json('POST', '/questions', $language, self::MEMBER, $session, $question));
    }

    /**
     * The member answers a public question, or their own.
     *
     * @param string $body Markdown, with images as ![name](image:id) from uploadImage
     *
     * @throws HelpException ErrorCode::INVALID with $fields['body'], ErrorCode::FORBIDDEN, ErrorCode::NOT_FOUND
     */
    public function answer(int $number, string $body, ?string $session = null, ?string $language = null): AnswerResult
    {
        return AnswerResult::fromArray($this->json('POST', self::questionPath($number) . '/answers', $language, self::MEMBER, $session, ['body' => $body]));
    }

    /**
     * «I have the same question»: on, or off again; on also follows it.
     * Whether it is on now. Not on one's own question (ErrorCode::FORBIDDEN).
     *
     * @throws HelpException
     */
    public function toggleSame(int $number, ?string $session = null, ?string $language = null): bool
    {
        return $this->toggled('POST', self::questionPath($number) . '/same', $language, $session);
    }

    /**
     * Follows the question, or no longer: whether the member follows it now.
     *
     * @throws HelpException
     */
    public function toggleFollow(int $number, ?string $session = null, ?string $language = null): bool
    {
        return $this->toggled('POST', self::questionPath($number) . '/follow', $language, $session);
    }

    /**
     * The asker marks an answer as the answer, or takes the mark away: whether
     * it is the answer now. Anyone else gets ErrorCode::FORBIDDEN.
     *
     * @throws HelpException
     */
    public function accept(int $number, string $answerId, ?string $session = null, ?string $language = null): bool
    {
        return $this->toggled('POST', self::questionPath($number) . '/accept', $language, $session, ['answer' => $answerId]);
    }

    /**
     * Marks an answer of someone else as helpful, or not: whether it is on
     * now. Not on one's own answer (ErrorCode::FORBIDDEN).
     *
     * @throws HelpException
     */
    public function toggleHelpful(int $number, string $answerId, ?string $session = null, ?string $language = null): bool
    {
        if ($answerId === '') {
            throw new InvalidArgumentException('Help: an answer has an id');
        }

        return $this->toggled('POST', self::questionPath($number) . '/answers/' . rawurlencode($answerId) . '/helpful', $language, $session);
    }

    /**
     * Reports the question, or one of its answers, to the team.
     *
     * @param string $answerId the answer's id; '' for the question itself
     * @param string $reason   what is wrong, at most 500 characters
     *
     * @throws HelpException ErrorCode::INVALID with $fields['reason']
     */
    public function report(int $number, string $answerId, string $reason, ?string $session = null, ?string $language = null): void
    {
        $body = ['reason' => $reason];
        if ($answerId !== '') {
            $body = ['answer' => $answerId] + $body;
        }

        $this->call('POST', self::questionPath($number) . '/report', $language, self::MEMBER, $session, $body);
    }

    /**
     * Mails a code of six digits to the address, for signIn; it works a
     * quarter of an hour. The answer is the same whether the address is a
     * member's or not: its message, for the visitor.
     *
     * @throws HelpException ErrorCode::INVALID with $fields['email']; ErrorCode::TOO_MANY after five
     *                       codes to the address in an hour
     */
    public function requestCode(string $email, ?string $language = null): string
    {
        $f = Fields::of($this->json('POST', '/members/code', $language, self::NO_MEMBER, null, ['email' => $email]), 'Accepted');

        return $f->string('message');
    }

    /**
     * Signs in with the code of the mail. Session::$session goes with the
     * calls of the member (withSession). Someone new is a member from now on
     * (Session::$new): let them choose a name (setName).
     *
     * @throws HelpException ErrorCode::CODE for a code that is wrong, expired or used;
     *                       ErrorCode::MEMBERS_LIMIT
     */
    public function signIn(string $email, string $code, ?string $language = null): Session
    {
        return Session::fromArray($this->json('POST', '/members/session', $language, self::NO_MEMBER, null, ['email' => $email, 'code' => trim($code)]));
    }

    /**
     * Signs out: the session ends.
     *
     * @throws HelpException
     */
    public function signOut(?string $session = null, ?string $language = null): void
    {
        $this->call('DELETE', '/members/session', $language, self::MEMBER, $session);
    }

    /**
     * The member signed in.
     *
     * @throws HelpException ErrorCode::SIGNED_OUT when the session ended
     */
    public function me(?string $session = null, ?string $language = null): Member
    {
        return Member::fromArray($this->json('GET', '/members/me', $language, self::MEMBER, $session));
    }

    /**
     * Changes the name the member goes by, also on what they wrote.
     *
     * @throws HelpException ErrorCode::INVALID with $fields['name']
     */
    public function setName(string $name, ?string $session = null, ?string $language = null): Member
    {
        return Member::fromArray($this->json('PUT', '/members/me', $language, self::MEMBER, $session, ['name' => $name]));
    }

    /**
     * Sends an image for a question or an answer: PNG, JPEG, WebP or GIF.
     * Put Image::$markdown in the text; until that text is sent, only the
     * member sees it.
     *
     * @param string $name        its name, for its Markdown, such as the file's: screenshot.png
     * @param string $contentType image/png, image/jpeg, image/webp or image/gif
     * @param string $data        the image itself
     *
     * @throws HelpException ErrorCode::INVALID with $fields['image']; ErrorCode::TOO_LARGE
     */
    public function uploadImage(string $name, string $contentType, string $data, ?string $session = null, ?string $language = null): Image
    {
        $contentType = strtolower(trim($contentType));
        if (preg_match('#^image/[a-z0-9.+-]+$#', $contentType) !== 1) {
            throw new InvalidArgumentException(sprintf('Help: an image is image/png, image/jpeg, image/webp or image/gif, not "%s"', $contentType));
        }

        $query = trim($name) === '' ? [] : ['name' => trim($name)];

        return Image::fromArray($this->json('POST', '/images', $language, self::MEMBER, $session, query: $query, raw: $data, rawType: $contentType));
    }

    /**
     * The path of question $number.
     */
    private static function questionPath(int $number): string
    {
        if ($number < 1) {
            throw new InvalidArgumentException(sprintf('Help: a question has a number from 1, not %d', $number));
        }

        return '/questions/' . $number;
    }

    /**
     * A mark that answers whether it is on now.
     *
     * @param array<string, string>|null $body
     *
     * @throws HelpException
     */
    private function toggled(string $method, string $path, ?string $language, ?string $session, ?array $body = null): bool
    {
        return Fields::of($this->json($method, $path, $language, self::MEMBER, $session, $body), 'Toggled')->bool('on');
    }

    /**
     * A call whose answer is a JSON object.
     *
     * @param self::NO_MEMBER|self::MAYBE_MEMBER|self::MEMBER   $member
     * @param array<string, string|null>|\JsonSerializable|null $body
     * @param array<string, string>                             $query
     *
     * @return array<array-key, mixed>
     *
     * @throws HelpException
     */
    private function json(
        string $method,
        string $path,
        ?string $language,
        int $member,
        ?string $session,
        array|\JsonSerializable|null $body = null,
        array $query = [],
        ?string $raw = null,
        string $rawType = '',
    ): array {
        $response = $this->call($method, $path, $language, $member, $session, $body, $query, $raw, $rawType);

        try {
            $answer = json_decode($response->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedResponseException(sprintf('Help: %s %s: the answer is no JSON of the API: %s', $method, $path, $e->getMessage()), 0, $e);
        }

        if (!is_array($answer) || ($answer !== [] && array_is_list($answer))) {
            throw new UnexpectedResponseException(sprintf('Help: %s %s: the answer is no object of the API', $method, $path));
        }

        return $answer;
    }

    /**
     * Sends one request, and gives its answer when the API took it.
     *
     * @param self::NO_MEMBER|self::MAYBE_MEMBER|self::MEMBER   $member whether the call sends the session, and needs one
     * @param array<string, string|null>|\JsonSerializable|null $body   JSON
     * @param array<string, string>                             $query
     * @param string|null                                       $raw    a body that is no JSON, of $rawType
     *
     * @throws ApiException       when the answer has a status of 400 or more
     * @throws TransportException when there is no answer
     * @throws NoSessionException when the call is for a member and there is no session
     */
    private function call(
        string $method,
        string $path,
        ?string $language,
        int $member,
        ?string $session,
        array|\JsonSerializable|null $body = null,
        array $query = [],
        ?string $raw = null,
        string $rawType = '',
    ): Response {
        $headers = [
            'Authorization' => 'Bearer ' . $this->key,
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];

        if ($this->isSecret() && filter_var($this->visitor, FILTER_VALIDATE_IP) !== false) {
            $headers[self::VISITOR_HEADER] = (string) $this->visitor;
        }

        // The session, when the call is for a member or may be. A session
        // that HTTP cannot carry is not sent: Help answers that the member
        // has to sign in.
        if ($member !== self::NO_MEMBER) {
            $session = trim($session ?? $this->session ?? '');
            if ($session === '' && $member === self::MEMBER) {
                throw new NoSessionException(sprintf('Help: %s %s is for a member signed in: give their session', $method, $path));
            }

            if (preg_match('/^[\x21-\x7E]+$/', $session) === 1) {
                $headers[self::MEMBER_HEADER] = $session;
            }
        }

        $payload = $raw;
        if ($raw !== null) {
            $headers['Content-Type'] = $rawType;
        } elseif ($body !== null) {
            try {
                $payload = Internal\Json::encode($body);
            } catch (\JsonException $e) {
                throw new InvalidArgumentException(sprintf('Help: %s %s: %s', $method, $path, $e->getMessage()), 0, $e);
            }

            $headers['Content-Type'] = 'application/json';
        }

        // The language goes both ways: lang, which the API reads first, when
        // it is a plain language such as da; Accept-Language always, so the
        // API picks the nearest it has.
        $language ??= $this->language;
        if ($language !== null && preg_match('/^[A-Za-z]{1,8}(-[A-Za-z0-9]{1,8})*$/', $language) === 1) {
            $headers['Accept-Language'] = $language;

            if (preg_match('/^[a-z]{2,3}$/', strtolower($language)) === 1) {
                $query['lang'] = strtolower($language);
            }
        }

        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $response = $this->transport->send(new Request($method, $url, $headers, $payload));
        if ($response->status >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $response;
    }
}
