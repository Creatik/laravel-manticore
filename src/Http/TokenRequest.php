<?php

declare(strict_types=1);

namespace Creatik\Manticore\Http;

use Manticoresearch\Request;

/**
 * POST /token. Creates or rotates a bearer token for the HTTP user.
 *
 * @see https://manual.manticoresearch.com/Security/Authentication_and_authorization
 */
final class TokenRequest extends Request
{
    /**
     * Endpoint path.
     */
    public function getPath()
    {
        return '/token';
    }

    /**
     * HTTP method.
     */
    public function getMethod()
    {
        return 'POST';
    }
}
