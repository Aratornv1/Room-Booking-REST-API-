<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\ApiException;
use Illuminate\Http\Request;
use JsonException;
use stdClass;

/**
 * Reads the body as a JSON object. Laravel would accept other formats and broken JSON.
 */
final class JsonBody
{
    public const int MAX_BYTES = 65536;

    /**
     * Call it only for requests that expect a body, after the access checks of the middleware.
     *
     * @return array<array-key, mixed>
     *
     * @throws ApiException
     */
    public static function read(Request $request): array
    {
        $body = $request->getContent();

        if (strlen($body) > self::MAX_BYTES) {
            throw new ApiException(413, 'payload_too_large', 'The request body is too large.');
        }

        $mediaType = strtolower(trim(explode(';', $request->headers->get('Content-Type') ?? '', 2)[0]));

        if ($mediaType !== 'application/json') {
            throw new ApiException(415, 'unsupported_media_type', 'The Content-Type must be application/json.');
        }

        try {
            // Decoding to objects first distinguishes {} from [].
            if (json_decode($body, false, 64, JSON_THROW_ON_ERROR) instanceof stdClass) {
                $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);

                if (is_array($data)) {
                    return $data;
                }
            }
        } catch (JsonException) {
            // Reported below with the same error as a wrong JSON type.
        }

        throw new ApiException(400, 'invalid_json', 'The request body must be a valid JSON object.');
    }
}
