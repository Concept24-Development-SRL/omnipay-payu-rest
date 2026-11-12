<?php

namespace Omnipay\PayURest;

use GuzzleHttp\Client as GuzzleClient;
use Http\Adapter\Guzzle7\Client as GuzzleAdapter;
use Omnipay\Common\AbstractGateway;
use Omnipay\Common\Http\Client;
use Omnipay\PayURest\Message\Notification;
use Omnipay\PayURest\Message\PurchaseRequest;
use Omnipay\PayURest\Message\RefundRequest;
use Omnipay\PayURest\Message\StatusRequest;
use Omnipay\PayURest\Message\VoidRequest;

/**
 * PayU REST API (OpenPayU v2.1): OAuth client_credentials, orders, refunds, signed notifications.
 *
 * Flow: purchase() → redirect to redirectUri → PayU notifies notifyUrl (acceptNotification) and sends the client to
 * continueUrl, where fetchTransaction() with the PayU orderId (kept from the purchase) gives the status.
 */
class Gateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'PayU REST';
    }

    public function getDefaultParameters(): array
    {
        return [
            'posId'        => '',
            'clientId'     => '',
            'clientSecret' => '',
            'secondKey'    => '',
            'currency'     => 'RON',
            'testMode'     => false,
        ];
    }

    /** Creating an order answers 302 with the JSON body: the HTTP client must not follow redirects. */
    protected function getDefaultHttpClient(): Client
    {
        return new Client(new GuzzleAdapter(new GuzzleClient(['allow_redirects' => false, 'http_errors' => false, 'timeout' => 30])));
    }

    public function getPosId(): ?string
    {
        return $this->getParameter('posId');
    }

    public function setPosId(?string $value): static
    {
        return $this->setParameter('posId', $value);
    }

    /** OAuth client_id (usually the POS id). */
    public function getClientId(): ?string
    {
        return $this->getParameter('clientId');
    }

    public function setClientId(?string $value): static
    {
        return $this->setParameter('clientId', $value);
    }

    public function getClientSecret(): ?string
    {
        return $this->getParameter('clientSecret');
    }

    public function setClientSecret(?string $value): static
    {
        return $this->setParameter('clientSecret', $value);
    }

    /** "Second key" (MD5) used to sign notifications. */
    public function getSecondKey(): ?string
    {
        return $this->getParameter('secondKey');
    }

    public function setSecondKey(?string $value): static
    {
        return $this->setParameter('secondKey', $value);
    }

    /** Optional API base URL (default: secure.payu.com, or secure.snd.payu.com in test mode). */
    public function getEndpoint(): ?string
    {
        return $this->getParameter('endpoint');
    }

    public function setEndpoint(?string $value): static
    {
        return $this->setParameter('endpoint', $value);
    }

    /** Creates the order (`POST /api/v2_1/orders`). */
    public function purchase(array $options = []): PurchaseRequest
    {
        return $this->createRequest(PurchaseRequest::class, $options);
    }

    /** Status of an order by its PayU orderId (`transactionReference`). */
    public function fetchTransaction(array $options = []): StatusRequest
    {
        return $this->createRequest(StatusRequest::class, $options);
    }

    /** Same as fetchTransaction: continueUrl carries no order id, so pass the orderId saved at purchase. */
    public function completePurchase(array $options = []): StatusRequest
    {
        return $this->createRequest(StatusRequest::class, $options);
    }

    /** Full (no amount) or partial refund (`POST /api/v2_1/orders/{orderId}/refunds`). */
    public function refund(array $options = []): RefundRequest
    {
        return $this->createRequest(RefundRequest::class, $options);
    }

    /** Cancels an order PayU is still processing (`DELETE /api/v2_1/orders/{orderId}`). */
    public function void(array $options = []): VoidRequest
    {
        return $this->createRequest(VoidRequest::class, $options);
    }

    /** The notification PayU POSTs to notifyUrl, read from the current request and checked against the second key. */
    public function acceptNotification(array $options = []): Notification
    {
        return new Notification($this->httpRequest, (string) ($options['secondKey'] ?? $this->getSecondKey()));
    }
}
