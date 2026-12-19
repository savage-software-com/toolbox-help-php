<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

/**
 * The codes of the API's errors (ApiException::$errorCode): every value of the
 * contract's Problem.error.
 */
enum ErrorCode: string
{
    /** No key, or one that is wrong or revoked (401). */
    case BAD_KEY = 'bad_key';
    /** A secret key sent from a browser (403). Revoke it. */
    case SECRET_IN_BROWSER = 'secret_in_browser';
    /** A public key used from a site not on the team's list, or from a server (403). */
    case ORIGIN = 'origin';
    /** The team's access to Help has ended (403). */
    case ENDED = 'ended';
    /** The call needs a member signed in: send their session (401). */
    case SIGN_IN = 'sign_in';
    /** The member's session ended: sign in again with a new code (401). */
    case SIGNED_OUT = 'signed_out';
    /** Help did not understand the request (400). */
    case BAD_JSON = 'bad_json';
    /** ApiException::$fields says per field what is wrong (422). */
    case INVALID = 'invalid';
    /** The code is wrong, expired or used (422); ask for a new one. */
    case CODE = 'code';
    /** The team's Help has as many members as its package allows (403). */
    case MEMBERS_LIMIT = 'members_limit';
    /** No such question or answer, or not one the visitor may see (404). */
    case NOT_FOUND = 'not_found';
    /** The visitor may see it, but not do this (403). */
    case FORBIDDEN = 'forbidden';
    /** The image is too big (413). */
    case TOO_LARGE = 'too_large';
    /** The image did not arrive whole (400). */
    case BAD_IMAGE = 'bad_image';
    /** Too many requests, or codes (429); see ApiException::$retryAfter. */
    case TOO_MANY = 'too_many';
    /** Help could not do it now (500); the message holds a request ID. */
    case SERVER_ERROR = 'server_error';
}
