<?php

namespace Omnipay\PayURest\Tests;

use GuzzleHttp\Psr7\Response as HttpResponse;
use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Common\Http\ClientInterface;
use Omnipay\Common\Message\NotificationInterface;
use Omnipay\PayURest\Gateway;
use Omnipay\PayURest\Message\AbstractRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Request;

class GatewayTest extends TestCase
{
    private const SECOND_KEY = 'b6ca15b0d1020e8094d9b5f8d163db54';

    /** @var list<array{method: string, uri: string, headers: array<string, string>, body: string}> */
    private array $sent = [];

    /** @var list<array{int, string}> */
    private array $answers = [];

    protected function setUp(): void
    {
        AbstractRequest::forgetTokens();
    }

    private function gateway(?Request $request = null): Gateway
    {
        $client = new class($this->sent, $this->answers) implements ClientInterface
        {
            public function __construct(private array &$sent, private array &$answers) {}

            public function request($method, $uri, array $headers = [], $body = null, $protocolVersion = '1.1'): ResponseInterface
            {
                $this->sent[]       = ['method' => $method, 'uri' => (string) $uri, 'headers' => $headers, 'body' => (string) $body];
                [$status, $content] = array_shift($this->answers) ?? [200, '{}'];

                return new HttpResponse($status, [], $content);
            }
        };

        return (new Gateway($client, $request ?? new Request))->initialize([
            'posId' => '523517', 'clientId' => '523517', 'clientSecret' => 'secret', 'secondKey' => self::SECOND_KEY, 'testMode' => true,
        ]);
    }

    private function answer(int $status, string $content): void
    {
        $this->answers[] = [$status, $content];
    }

    private function token(): void
    {
        $this->answer(200, '{"access_token":"tok-1","token_type":"bearer","expires_in":43199,"grant_type":"client_credentials"}');
    }

    public function test_purchase_creates_the_order_and_redirects_to_payu(): void
    {
        $this->token();
        $this->answer(302, '{"status":{"statusCode":"SUCCESS"},"redirectUri":"https://merch-prod.snd.payu.com/pay/?orderId=ORD1","orderId":"ORD1","extOrderId":"C24-77-ab12"}');

        $response = $this->gateway()->purchase([
            'amount'    => '122.89', 'description' => 'Comanda C24-77', 'transactionId' => 'C24-77-ab12', 'returnUrl' => 'https://shop.ro/pay/77',
            'notifyUrl' => 'https://shop.ro/ipn', 'clientIp' => '10.1.2.3', 'language' => 'ro', 'buyer' => ['email' => 'ana@example.com', 'firstName' => 'Ana'],
        ])->send();

        $this->assertSame('https://secure.snd.payu.com/pl/standard/user/oauth/authorize', $this->sent[0]['uri']);
        parse_str($this->sent[0]['body'], $oauth);
        $this->assertSame(['grant_type' => 'client_credentials', 'client_id' => '523517', 'client_secret' => 'secret'], $oauth);

        $this->assertSame('POST', $this->sent[1]['method']);
        $this->assertSame('https://secure.snd.payu.com/api/v2_1/orders', $this->sent[1]['uri']);
        $this->assertSame('Bearer tok-1', $this->sent[1]['headers']['Authorization']);
        $this->assertSame([
            'notifyUrl'   => 'https://shop.ro/ipn', 'continueUrl' => 'https://shop.ro/pay/77', 'customerIp' => '10.1.2.3', 'merchantPosId' => '523517',
            'description' => 'Comanda C24-77', 'currencyCode' => 'RON', 'totalAmount' => '12289', 'extOrderId' => 'C24-77-ab12',
            'buyer'       => ['email' => 'ana@example.com', 'firstName' => 'Ana', 'language' => 'ro'],
            'products'    => [['name' => 'Comanda C24-77', 'unitPrice' => '12289', 'quantity' => '1']],
        ], json_decode($this->sent[1]['body'], true));

        $this->assertTrue($response->isRedirect());
        $this->assertFalse($response->isSuccessful());
        $this->assertSame('https://merch-prod.snd.payu.com/pay/?orderId=ORD1', $response->getRedirectUrl());
        $this->assertSame('ORD1', $response->getTransactionReference());
        $this->assertSame('C24-77-ab12', $response->getTransactionId());
        $this->assertSame([], $response->getRedirectData(), 'no credentials ever reach the browser');
    }

    #[DataProvider('amounts')]
    public function test_amount_is_sent_exactly_in_minor_units(string $amount, string $minor): void
    {
        $this->token();
        $this->answer(302, '{"status":{"statusCode":"SUCCESS"},"redirectUri":"https://x","orderId":"O"}');
        $this->gateway()->purchase(['amount' => $amount, 'description' => 'x', 'returnUrl' => 'https://x'])->send();

        $this->assertSame($minor, json_decode($this->sent[1]['body'], true)['totalAmount']);
    }

    public static function amounts(): array
    {
        return [['1.10', '110'], ['19.99', '1999'], ['0.29', '29'], ['1000.00', '100000']];
    }

    public function test_the_oauth_token_is_reused_until_it_expires(): void
    {
        $this->token();
        $this->answer(200, '{"orders":[{"orderId":"O1","status":"NEW"}],"status":{"statusCode":"SUCCESS"}}');
        $this->answer(200, '{"orders":[{"orderId":"O1","status":"NEW"}],"status":{"statusCode":"SUCCESS"}}');
        $gateway = $this->gateway();
        $gateway->fetchTransaction(['transactionReference' => 'O1'])->send();
        $gateway->fetchTransaction(['transactionReference' => 'O1'])->send();

        $this->assertCount(3, $this->sent, 'one OAuth call for two API calls');
        $this->assertSame('https://secure.snd.payu.com/api/v2_1/orders/O1', $this->sent[2]['uri']);
    }

    public function test_live_endpoint_and_refused_order(): void
    {
        $this->token();
        $this->answer(400, '{"status":{"statusCode":"ERROR_VALUE_INVALID","codeLiteral":"INVALID_EXT_ORDER_ID","statusDesc":"Invalid value for extOrderId"}}');
        $response = $this->gateway()->setTestMode(false)->purchase(['amount' => '10.00', 'description' => 'x', 'returnUrl' => 'https://x'])->send();

        $this->assertSame('https://secure.payu.com/api/v2_1/orders', $this->sent[1]['uri']);
        $this->assertFalse($response->isRedirect());
        $this->assertSame('ERROR_VALUE_INVALID', $response->getCode());
        $this->assertSame('Invalid value for extOrderId', $response->getMessage());
    }

    public function test_failed_oauth_throws(): void
    {
        $this->answer(401, '{"error":"invalid_client","error_description":"Bad client credentials"}');
        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessage('Bad client credentials');

        $this->gateway()->fetchTransaction(['transactionReference' => 'O1'])->send();
    }

    /**
     * @return array<string, array{string, bool, bool, bool}>
     */
    public static function statuses(): array
    {
        // status => successful (paid), pending, cancelled
        return [
            'NEW'                      => ['NEW', false, true, false],
            'PENDING'                  => ['PENDING', false, true, false],
            'WAITING_FOR_CONFIRMATION' => ['WAITING_FOR_CONFIRMATION', false, true, false],
            'COMPLETED'                => ['COMPLETED', true, false, false],
            'CANCELED'                 => ['CANCELED', false, false, true],
        ];
    }

    #[DataProvider('statuses')]
    public function test_order_statuses(string $status, bool $successful, bool $pending, bool $cancelled): void
    {
        $this->token();
        $this->answer(200, '{"orders":[{"orderId":"O1","extOrderId":"C24-1","status":"'.$status.'","totalAmount":"12289","currencyCode":"RON","payMethod":{"type":"PBL"}}],'
            .'"properties":[{"name":"PAYMENT_ID","value":"5000068718"}],"status":{"statusCode":"SUCCESS","statusDesc":"Request processing successful"}}');
        $response = $this->gateway()->fetchTransaction(['transactionReference' => 'O1'])->send();

        $this->assertSame([$successful, $pending, $cancelled], [$response->isSuccessful(), $response->isPending(), $response->isCancelled()]);
        $this->assertSame($status, $response->getOrderStatus());
        $this->assertSame('O1', $response->getTransactionReference());
        $this->assertSame('C24-1', $response->getTransactionId());
        $this->assertSame(12289, $response->getAmountInteger());
        $this->assertSame('5000068718', $response->getPaymentId());
    }

    public function test_unknown_order(): void
    {
        $this->token();
        $this->answer(404, '{"status":{"statusCode":"DATA_NOT_FOUND","severity":"INFO","statusDesc":"Could not find data for given criteria."}}');
        $response = $this->gateway()->fetchTransaction(['transactionReference' => 'nope'])->send();

        $this->assertFalse($response->isSuccessful());
        $this->assertFalse($response->isPending());
        $this->assertNull($response->getOrderStatus());
        $this->assertSame('DATA_NOT_FOUND', $response->getCode());
    }

    public function test_status_without_order_id_is_refused_before_any_call(): void
    {
        $this->expectException(InvalidRequestException::class);

        try {
            $this->gateway()->completePurchase()->send();
        } finally {
            $this->assertSame([], $this->sent);
        }
    }

    public function test_refund_full_and_partial_and_void(): void
    {
        $this->token();
        $this->answer(200, '{"orderId":"O1","refund":{"refundId":"R1","amount":"12289","status":"PENDING"},"status":{"statusCode":"SUCCESS"}}');
        $this->answer(200, '{"orderId":"O1","refund":{"refundId":"R2","amount":"110","status":"PENDING"},"status":{"statusCode":"SUCCESS"}}');
        $this->answer(200, '{"orderId":"O1","extOrderId":"C24-1","status":{"statusCode":"SUCCESS"}}');
        $gateway = $this->gateway();

        $full    = $gateway->refund(['transactionReference' => 'O1', 'description' => 'Retur'])->send();
        $partial = $gateway->refund(['transactionReference' => 'O1', 'amount' => '1.10'])->send();
        $void    = $gateway->void(['transactionReference' => 'O1'])->send();

        $this->assertSame('https://secure.snd.payu.com/api/v2_1/orders/O1/refunds', $this->sent[1]['uri']);
        $this->assertSame(['refund' => ['description' => 'Retur']], json_decode($this->sent[1]['body'], true), 'no amount = full refund');
        $this->assertSame(['refund' => ['description' => 'Refund', 'amount' => '110']], json_decode($this->sent[2]['body'], true));
        $this->assertSame(['DELETE', 'https://secure.snd.payu.com/api/v2_1/orders/O1'], [$this->sent[3]['method'], $this->sent[3]['uri']]);
        $this->assertTrue($full->isSuccessful() && $partial->isSuccessful() && $void->isSuccessful());
    }

    private function notification(string $body, ?string $signature, string $algorithm = 'MD5'): Request
    {
        $request = new Request([], [], [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        if ($signature !== null) {
            $request->headers->set('OpenPayu-Signature', "sender=checkout;signature={$signature};algorithm={$algorithm};content=DOCUMENT");
        }

        return $request;
    }

    public function test_signed_notification_is_accepted(): void
    {
        $body         = '{"order":{"orderId":"O1","extOrderId":"C24-77-ab12","status":"COMPLETED","totalAmount":"12289","currencyCode":"RON"},"localReceiptDateTime":"2026-11-12T14:40:00.000+02:00","properties":[{"name":"PAYMENT_ID","value":"5000"}]}';
        $notification = $this->gateway($this->notification($body, md5($body.self::SECOND_KEY)))->acceptNotification();

        $this->assertTrue($notification->isValid());
        $this->assertSame(NotificationInterface::STATUS_COMPLETED, $notification->getTransactionStatus());
        $this->assertSame('O1', $notification->getTransactionReference());
        $this->assertSame('C24-77-ab12', $notification->getTransactionId());
        $this->assertSame(12289, $notification->getAmountInteger());
    }

    public function test_sha256_signed_and_cancelled_notification(): void
    {
        $body         = '{"order":{"orderId":"O2","status":"CANCELED","totalAmount":"100"}}';
        $notification = $this->gateway($this->notification($body, hash('sha256', $body.self::SECOND_KEY), 'SHA-256'))->acceptNotification();

        $this->assertTrue($notification->isValid());
        $this->assertSame(NotificationInterface::STATUS_FAILED, $notification->getTransactionStatus());
        $this->assertTrue($notification->isCancelled());
    }

    #[DataProvider('forgedNotifications')]
    public function test_forged_notification_is_rejected(?string $signature, string $body): void
    {
        $notification = $this->gateway($this->notification($body, $signature))->acceptNotification();

        $this->assertFalse($notification->isValid());
        $this->assertSame(NotificationInterface::STATUS_FAILED, $notification->getTransactionStatus());
    }

    public static function forgedNotifications(): array
    {
        $body = '{"order":{"orderId":"O1","status":"COMPLETED"}}';

        return [
            'no signature header'        => [null, $body],
            'signed with another key'    => [md5($body.'other-key'), $body],
            'body changed after signing' => [md5($body.self::SECOND_KEY), str_replace('O1', 'O9', $body)],
        ];
    }

    public function test_credentials_are_required(): void
    {
        $this->expectException(InvalidRequestException::class);

        $this->gateway()->setClientSecret('')->fetchTransaction(['transactionReference' => 'O1'])->send();
    }
}
