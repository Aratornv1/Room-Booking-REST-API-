<?php

declare(strict_types=1);

namespace Roombook\Http;

final readonly class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status = 200,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $body = json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        );

        return new self($status, $body, ['Content-Type' => 'application/json; charset=utf-8'] + $headers);
    }

    /**
     * @param array<array-key, mixed> $details
     * @param array<string, string> $headers
     */
    public static function error(
        int $status,
        string $code,
        string $message,
        array $details = [],
        array $headers = [],
    ): self {
        return self::json(
            ['error' => ['code' => $code, 'message' => $message, 'details' => (object) $details]],
            $status,
            $headers,
        );
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, $body, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return new self($this->status, $this->body, array_merge($this->headers, $headers));
    }

    public function send(): void
    {
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        // After the headers: PHP changes the status to 302 for a "Location" header,
        // unless the status is 201 or a redirect already.
        http_response_code($this->status);

        echo $this->body;
    }
}
