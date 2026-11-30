<?php

declare(strict_types=1);

namespace Roombook\Http;

use Closure;

final readonly class MiddlewareSet
{
    /**
     * @param Closure(Request, Closure(Request): Response): Response $authenticate
     * @param Closure(Request, Closure(Request): Response): Response $verifyCsrfToken
     * @param Closure(Request, Closure(Request): Response): Response $requireAdmin
     * @param Closure(Request, Closure(Request): Response): Response $showUnauthorizedAsHtml
     */
    public function __construct(
        public Closure $authenticate,
        public Closure $verifyCsrfToken,
        public Closure $requireAdmin,
        public Closure $showUnauthorizedAsHtml,
    ) {
    }
}
