<?php

declare(strict_types=1);

namespace Roombook\Http\Middleware;

use Closure;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Rendering\Html\UnauthorizedPageRenderer;

/**
 * Shows the 401 error of a page as HTML. List it before the Authenticate middleware.
 */
final readonly class HtmlUnauthorized
{
    public function __construct(private UnauthorizedPageRenderer $renderer)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function __invoke(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } catch (HttpException $exception) {
            if ($exception->status !== 401) {
                throw $exception;
            }

            return Response::html($this->renderer->render(), 401);
        }
    }
}
