<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Exception;

use RuntimeException;
use SavageSoftware\Help\ErrorCode;
use SavageSoftware\Help\Http\Response;

/**
 * A request the API refused or could not do: an answer with a status of 400
 * or more.
 *
 * getMessage() is a sentence for a person, in the language asked; show it
 * as it is. getCode() is the HTTP status, as $status.
 */
final class ApiException extends RuntimeException implements HelpException
{
    /**
     * @param ErrorCode|null        $errorCode  what to act on; null when the answer was no error of the
     *                                          API, or one this client does not know yet ($error)
     * @param array<string, string> $fields     per field what is wrong, for ErrorCode::INVALID and
     *                                          ErrorCode::CODE: title, body, category, tags, email, code,
     *                                          name, reason, image, sort
     * @param int|null              $retryAfter seconds to wait (Retry-After), for ErrorCode::TOO_MANY
     * @param string                $error      the error as the API wrote it; '' when it was no error of the API
     */
    public function __construct(
        public readonly int $status,
        public readonly ?ErrorCode $errorCode,
        string $message,
        public readonly array $fields = [],
        public readonly ?int $retryAfter = null,
        public readonly string $error = '',
    ) {
        parent::__construct($message, $status);
    }

    /**
     * Whether this is an error of the API with $errorCode.
     */
    public function is(ErrorCode $errorCode): bool
    {
        return $this->errorCode === $errorCode;
    }

    /**
     * Whether the member has to sign in (again): ErrorCode::SIGN_IN, when the
     * call needs a member and had no session, or ErrorCode::SIGNED_OUT, when
     * the session ended.
     */
    public function isSignedOut(): bool
    {
        return $this->errorCode === ErrorCode::SIGN_IN || $this->errorCode === ErrorCode::SIGNED_OUT;
    }

    /**
     * The error of an answer with a status of 400 or more. An answer that is
     * no error of the API (a proxy's page, say) keeps its text as the
     * message, with no error code.
     */
    public static function fromResponse(Response $response): self
    {
        $retry = trim($response->header('Retry-After'));
        $retryAfter = $retry !== '' && ctype_digit($retry) ? (int) $retry : null;

        $problem = null;
        if ($response->mediaType() === 'application/json') {
            try {
                $problem = json_decode($response->body, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $problem = null;
            }
        }

        if (!is_array($problem) || !is_string($problem['error'] ?? null) || $problem['error'] === '') {
            $text = trim($response->body);

            return new self($response->status, null, $text !== '' ? $text : 'HTTP ' . $response->status, retryAfter: $retryAfter);
        }

        $fields = [];
        if (is_array($problem['fields'] ?? null)) {
            foreach ($problem['fields'] as $name => $why) {
                if (is_string($why)) {
                    $fields[(string) $name] = $why;
                }
            }
        }

        $message = is_string($problem['message'] ?? null) ? $problem['message'] : '';

        return new self(
            $response->status,
            ErrorCode::tryFrom($problem['error']),
            $message,
            $fields,
            $retryAfter,
            $problem['error'],
        );
    }
}
