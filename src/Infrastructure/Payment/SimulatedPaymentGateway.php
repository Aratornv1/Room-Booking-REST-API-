<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Payment;

use Roombook\Services\Payment\PaymentGatewayInterface;
use Roombook\Services\Payment\PaymentResult;
use RuntimeException;
use SensitiveParameter;

/**
 * A payment provider for development and tests. No money moves. It keeps its own records in
 * a file of JSON lines, as a real provider does on its side. Tokens are not stored.
 *
 * Tokens: "tok_success" pays; "tok_lost_response" pays, but the answer is lost;
 * "tok_no_connection" does not reach the provider; every other token is declined.
 */
final readonly class SimulatedPaymentGateway implements PaymentGatewayInterface
{
    private const string CHARGE = 'charge';

    private const string REFUND = 'refund';

    private const string SUCCEEDED = 'succeeded';

    private const string DECLINED = 'declined';

    public function __construct(private string $ledgerPath)
    {
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function charge(string $key, int $amountCents, #[SensitiveParameter] string $token): PaymentResult
    {
        if ($token === 'tok_no_connection') {
            return PaymentResult::Unknown;
        }

        $isPaid = in_array($token, ['tok_success', 'tok_lost_response'], true);
        $stored = $this->recordOnce($key, $isPaid ? self::SUCCEEDED : self::DECLINED, $amountCents);

        return $token === 'tok_lost_response' ? PaymentResult::Unknown : self::toResult($stored);
    }

    public function finalize(string $key): PaymentResult
    {
        // Without a charge, a declined one is recorded, so a late request cannot take money.
        return self::toResult($this->recordOnce($key, self::DECLINED, 0));
    }

    public function refund(string $key): bool
    {
        return $this->withLedger(function (array $records, callable $append) use ($key): bool {
            if (($records[self::CHARGE . ' ' . $key] ?? null) !== self::SUCCEEDED) {
                return false;
            }

            if (!isset($records[self::REFUND . ' ' . $key])) {
                $append(['operation' => self::REFUND, 'key' => $key, 'result' => self::SUCCEEDED]);
            }

            return true;
        });
    }

    private static function toResult(string $stored): PaymentResult
    {
        return $stored === self::SUCCEEDED ? PaymentResult::Succeeded : PaymentResult::Declined;
    }

    /**
     * Stores the result of a charge unless the key already has one.
     *
     * @return string The stored result
     */
    private function recordOnce(string $key, string $result, int $amountCents): string
    {
        return $this->withLedger(
            function (array $records, callable $append) use ($key, $result, $amountCents): string {
                $existing = $records[self::CHARGE . ' ' . $key] ?? null;

                if ($existing !== null) {
                    return $existing;
                }

                $append([
                    'operation' => self::CHARGE,
                    'key' => $key,
                    'result' => $result,
                    'amount_cents' => $amountCents,
                ]);

                return $result;
            },
        );
    }

    /**
     * Runs the operation while no other process can read or change the records.
     *
     * @template T
     *
     * @param callable(array<string, string>, callable(array<string, int|string>): void): T $operation
     *
     * @return T
     */
    private function withLedger(callable $operation): mixed
    {
        $directory = dirname($this->ledgerPath);

        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the directory of the payment records.');
        }

        $file = fopen($this->ledgerPath, 'c+');

        if ($file === false || !flock($file, LOCK_EX)) {
            throw new RuntimeException('Cannot open the payment records.');
        }

        try {
            $records = [];

            while (($line = fgets($file)) !== false) {
                $record = json_decode($line, true, 4, JSON_THROW_ON_ERROR);

                if (
                    !is_array($record)
                    || !is_string($record['operation'] ?? null)
                    || !is_string($record['key'] ?? null)
                    || !is_string($record['result'] ?? null)
                ) {
                    throw new RuntimeException('Unexpected payment record.');
                }

                $records[$record['operation'] . ' ' . $record['key']] = $record['result'];
            }

            return $operation($records, static function (array $record) use ($file): void {
                fseek($file, 0, SEEK_END);
                fwrite($file, json_encode($record, JSON_THROW_ON_ERROR) . "\n");
                fflush($file);
            });
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }
}
