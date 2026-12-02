<?php

declare(strict_types=1);

namespace App\Http;

use InvalidArgumentException;

/**
 * Finds the address of the client. Without trusted proxies it is the address of the connection.
 * The X-Forwarded-For header is read only when the connection comes from a trusted proxy,
 * because every client can set this header.
 */
final readonly class ClientAddressResolver
{
    /** @var list<string> Addresses in binary form, so that each address has one form */
    private array $trustedProxies;

    /**
     * @param list<string> $trustedProxies IP addresses
     *
     * @throws InvalidArgumentException
     */
    public function __construct(array $trustedProxies = [])
    {
        $this->trustedProxies = array_map(
            static fn (string $address): string => self::toBinary($address)
                ?? throw new InvalidArgumentException('Each entry of TRUSTED_PROXIES must be an IP address.'),
            $trustedProxies,
        );
    }

    /**
     * @param string $list IP addresses separated by commas; it can be empty
     */
    public static function fromList(string $list): self
    {
        return new self(array_values(array_filter(
            array_map(trim(...), explode(',', $list)),
            static fn (string $address): bool => $address !== '',
        )));
    }

    /**
     * @param string $remoteAddress The address of the connection
     * @param string $forwardedFor  The X-Forwarded-For header; it can be empty
     */
    public function resolve(string $remoteAddress, string $forwardedFor): string
    {
        $address = $remoteAddress;

        if (!$this->isTrusted($address)) {
            return $address;
        }

        // Each proxy appends the address it saw, so only the end of the list can be trusted.
        $forwarded = array_reverse(explode(',', $forwardedFor));

        foreach ($forwarded as $entry) {
            $entry = trim($entry);

            if (self::toBinary($entry) === null) {
                break;
            }

            $address = $entry;

            if (!$this->isTrusted($address)) {
                break;
            }
        }

        return $address;
    }

    private function isTrusted(string $address): bool
    {
        $binary = self::toBinary($address);

        return $binary !== null && in_array($binary, $this->trustedProxies, true);
    }

    private static function toBinary(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $binary = inet_pton($address);

        return $binary === false ? null : $binary;
    }
}
