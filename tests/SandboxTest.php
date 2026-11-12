<?php

namespace Omnipay\PayURest\Tests;

use Omnipay\PayURest\Gateway;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Against PayU's sandbox (secure.snd.payu.com) with the sandbox POS data:
 * PAYU_POS_ID=… PAYU_CLIENT_ID=… PAYU_CLIENT_SECRET=… vendor/bin/phpunit --group sandbox
 */
#[Group('sandbox')]
class SandboxTest extends TestCase
{
    public function test_create_order_then_read_it_in_ron(): void
    {
        foreach (['PAYU_POS_ID', 'PAYU_CLIENT_ID', 'PAYU_CLIENT_SECRET'] as $name) {
            if (! getenv($name)) {
                $this->markTestSkipped("{$name} not set");
            }
        }

        $gateway = (new Gateway)->initialize([
            'posId' => getenv('PAYU_POS_ID'), 'clientId' => getenv('PAYU_CLIENT_ID'), 'clientSecret' => getenv('PAYU_CLIENT_SECRET'), 'testMode' => true,
        ]);

        $purchase = $gateway->purchase([
            'amount'    => '1.10', 'currency' => 'RON', 'description' => 'omnipay-payu-rest sandbox', 'transactionId' => 'sandbox-'.bin2hex(random_bytes(6)),
            'returnUrl' => 'https://example.com/payu/return', 'notifyUrl' => 'https://example.com/payu/notify', 'language' => 'ro',
            'buyer'     => ['email' => 'sandbox@example.com'],
        ])->send();

        $this->assertTrue($purchase->isRedirect(), (string) $purchase->getMessage());
        $this->assertStringContainsString('payu.com', (string) $purchase->getRedirectUrl());

        $status = $gateway->fetchTransaction(['transactionReference' => $purchase->getTransactionReference()])->send();
        $this->assertTrue($status->isPending(), (string) $status->getOrderStatus());
        $this->assertSame(110, $status->getAmountInteger());
        $this->assertSame('RON', $status->getCurrency());
    }
}
