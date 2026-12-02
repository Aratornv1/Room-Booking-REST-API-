<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Rendering\Html\UnauthorizedPageRenderer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HtmlResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the 401 error of a page as HTML. List it before the Authenticate middleware.
 */
final readonly class ShowUnauthorizedAsHtml
{
    public function __construct(private UnauthorizedPageRenderer $renderer)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Laravel turns an error of a later middleware into a response before it returns here.
        return $response->getStatusCode() === 401
            ? new HtmlResponse($this->renderer->render(), 401, ['Content-Type' => 'text/html; charset=utf-8'])
            : $response;
    }
}
