<?php

declare(strict_types=1);

namespace Tests\Unit\Payment;

use App\Payment\PaymentGatewayFactory;
use App\Payment\SimulatedPaymentGateway;
use App\Payment\UnavailablePaymentGateway;
use App\Services\Payment\PaymentResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SimulatedPaymentGatewayTest extends TestCase
{
    private string $path = '';

    private SimulatedPaymentGateway $gateway;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/roombook-ledger-' . bin2hex(random_bytes(6)) . '.jsonl';
        $this->gateway = new SimulatedPaymentGateway($this->path);
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testARepeatedChargeTakesMoneyOnce(): void
    {
        $first = $this->gateway->charge('key', 500, 'tok_success');
        $second = $this->gateway->charge('key', 500, 'tok_success');

        self::assertSame([PaymentResult::Succeeded, PaymentResult::Succeeded], [$first, $second]);
        self::assertCount(1, $this->lines());
    }

    public function testAFinalizedKeyWithoutAChargeCannotBeChargedLater(): void
    {
        $final = $this->gateway->finalize('key');
        $late = $this->gateway->charge('key', 500, 'tok_success');

        self::assertSame([PaymentResult::Declined, PaymentResult::Declined], [$final, $late]);
    }

    public function testALostAnswerStillTakesTheMoney(): void
    {
        $answer = $this->gateway->charge('key', 500, 'tok_lost_response');

        self::assertSame(PaymentResult::Unknown, $answer);
        self::assertSame(PaymentResult::Succeeded, $this->gateway->finalize('key'));
    }

    public function testOnlyASuccessfulChargeIsRefundedAndOnlyOnce(): void
    {
        $this->gateway->charge('paid', 500, 'tok_success');
        $this->gateway->charge('refused', 500, 'tok_declined');

        self::assertFalse($this->gateway->refund('refused'));
        self::assertFalse($this->gateway->refund('missing'));
        self::assertTrue($this->gateway->refund('paid'));
        self::assertTrue($this->gateway->refund('paid'));
        self::assertCount(3, $this->lines());
    }

    /**
     * @param class-string $expected
     */
    #[DataProvider('environments')]
    public function testOnlyDevelopmentAndTestsUseTheSimulation(string $appEnv, string $expected): void
    {
        $gateway = PaymentGatewayFactory::create($appEnv, sys_get_temp_dir() . '/roombook-ledger.jsonl');

        self::assertInstanceOf($expected, $gateway);
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function environments(): iterable
    {
        yield 'development' => ['local', SimulatedPaymentGateway::class];
        yield 'test' => ['testing', SimulatedPaymentGateway::class];
        yield 'production' => ['production', UnavailablePaymentGateway::class];
        yield 'an old name' => ['dev', UnavailablePaymentGateway::class];
        yield 'not set' => ['', UnavailablePaymentGateway::class];
    }

    /**
     * @return list<string>
     */
    private function lines(): array
    {
        return file($this->path, FILE_IGNORE_NEW_LINES) ?: [];
    }
}
