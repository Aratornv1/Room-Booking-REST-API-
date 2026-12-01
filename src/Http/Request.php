<?php

declare(strict_types=1);

namespace Roombook\Http;

use JsonException;
use Roombook\Domain\User\User;
use Roombook\Http\Exception\HttpException;
use stdClass;

final readonly class Request
{
    public const int MAX_BODY_BYTES = 65536;

    public string $method;

    /** @var array<string, string> Header values indexed by lowercase name */
    private array $headers;

    /**
     * @param array<array-key, mixed> $query
     * @param array<string, string>   $headers
     * @param array<string, string>   $routeParameters
     */
    public function __construct(
        string $method,
        public string $path,
        public array $query = [],
        array $headers = [],
        private string $body = '',
        private array $routeParameters = [],
        public string $remoteAddress = '',
        public ?User $user = null,
    ) {
        $this->method = strtoupper($method);
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    public static function fromGlobals(): self
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && is_string($value) && str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, 5))] = $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['CONTENT-TYPE'] = $_SERVER['CONTENT_TYPE'];
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        // Forwarding headers are read only by ClientAddressResolver, because a client can set them.
        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

        // One extra byte is enough to detect a body over the limit.
        $body = file_get_contents('php://input', length: self::MAX_BODY_BYTES + 1);

        return new self(
            is_string($method) ? $method : 'GET',
            // parse_url() would treat a path such as "//name" as a host.
            explode('?', is_string($uri) ? $uri : '/', 2)[0],
            $_GET,
            $headers,
            $body === false ? '' : $body,
            remoteAddress: is_string($remoteAddress) ? $remoteAddress : '',
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function routeParameter(string $name): ?string
    {
        return $this->routeParameters[$name] ?? null;
    }

    /**
     * @param array<string, string> $routeParameters
     */
    public function withRouteParameters(array $routeParameters): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->headers,
            $this->body,
            $routeParameters,
            $this->remoteAddress,
            $this->user,
        );
    }

    public function withUser(User $user): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->headers,
            $this->body,
            $this->routeParameters,
            $this->remoteAddress,
            $user,
        );
    }

    /**
     * Reads the body as a JSON object.
     *
     * Call it only in handlers that expect a body, after the access checks of the middleware.
     *
     * @return array<array-key, mixed>
     *
     * @throws HttpException
     */
    public function json(): array
    {
        if (strlen($this->body) > self::MAX_BODY_BYTES) {
            throw new HttpException(413, 'payload_too_large', 'The request body is too large.');
        }

        $mediaType = strtolower(trim(explode(';', $this->header('Content-Type') ?? '', 2)[0]));

        if ($mediaType !== 'application/json') {
            throw new HttpException(
                415,
                'unsupported_media_type',
                'The Content-Type must be application/json.',
            );
        }

        try {
            // Decoding to objects first distinguishes {} from [].
            if (json_decode($this->body, false, 64, JSON_THROW_ON_ERROR) instanceof stdClass) {
                $data = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);

                if (is_array($data)) {
                    return $data;
                }
            }
        } catch (JsonException) {
            // Reported below with the same error as a wrong JSON type.
        }

        throw new HttpException(400, 'invalid_json', 'The request body must be a valid JSON object.');
    }
}
