<?php

declare(strict_types=1);

namespace Tests\Integration\Api;

use CurlHandle;
use RuntimeException;

/**
 * Keeps the session cookie itself, because the cookie is "Secure" and the test server uses HTTP.
 */
final class ApiClient
{
    /** The value of the session cookie. It is encrypted and changes with every response. */
    public ?string $sessionCookie = null;

    public ?string $csrfToken = null;

    public function __construct(private readonly string $baseUrl)
    {
    }

    /**
     * @param non-empty-string                 $method
     * @param array<string, mixed>|string|null $body
     * @param array<string, string>            $headers
     */
    public function request(
        string $method,
        string $path,
        array|string|null $body = null,
        array $headers = [],
    ): ApiResponse {
        $responseHeaders = [];
        $handle = $this->handle($method, $path, $body, $headers, $responseHeaders);
        $content = curl_exec($handle);

        if (!is_string($content)) {
            throw new RuntimeException('The request failed: ' . curl_error($handle));
        }

        return $this->response($handle, $responseHeaders, $content);
    }

    /**
     * Prepares a request, for use alone or with curl_multi.
     *
     * @param non-empty-string                 $method
     * @param array<string, mixed>|string|null $body
     * @param array<string, string>            $headers
     * @param array<string, list<string>>      $responseHeaders Filled while the request runs
     */
    public function handle(
        string $method,
        string $path,
        array|string|null $body,
        array $headers,
        array &$responseHeaders,
    ): CurlHandle {
        if ($body !== null) {
            $headers += ['Content-Type' => 'application/json'];
        }

        if ($this->csrfToken !== null) {
            $headers += ['X-CSRF-Token' => $this->csrfToken];
        }

        if ($this->sessionCookie !== null) {
            $headers += ['Cookie' => 'roombook_session=' . $this->sessionCookie];
        }

        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $handle = curl_init($this->baseUrl . $path);

        if ($handle === false) {
            throw new RuntimeException('Cannot prepare the request.');
        }

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);

                if (count($parts) === 2) {
                    $responseHeaders[strtolower($parts[0])][] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);

        if ($body !== null) {
            $payload = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body;
            curl_setopt($handle, CURLOPT_POSTFIELDS, $payload);
        }

        return $handle;
    }

    /**
     * @param array<string, list<string>> $headers
     */
    public function response(CurlHandle $handle, array $headers, string $content): ApiResponse
    {
        foreach ($headers['set-cookie'] ?? [] as $cookie) {
            if (preg_match('/^roombook_session=([^;]*)/', $cookie, $matches) === 1) {
                // A browser removes a cookie with an age of zero.
                $this->sessionCookie = stripos($cookie, 'Max-Age=0') !== false ? null : $matches[1];
            }
        }

        return new ApiResponse(curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $headers, $content);
    }

    public function fetchCsrfToken(): string
    {
        $response = $this->request('GET', '/api/csrf-token');

        return $this->csrfToken = $response->string('data', 'csrf_token');
    }
}
