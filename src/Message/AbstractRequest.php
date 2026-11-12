<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Common\Message\AbstractRequest as BaseRequest;
use Omnipay\Common\Message\ResponseInterface;

abstract class AbstractRequest extends BaseRequest
{
    public const LIVE_ENDPOINT = 'https://secure.payu.com';

    public const TEST_ENDPOINT = 'https://secure.snd.payu.com';

    /** @var array<string, array{token: string, expires: int}> OAuth tokens by endpoint + client, reused until shortly before they expire. */
    private static array $tokens = [];

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function createResponse(array $data, int $status): ResponseInterface;

    public function getPosId(): ?string
    {
        return $this->getParameter('posId');
    }

    public function setPosId(?string $value): static
    {
        return $this->setParameter('posId', $value);
    }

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

    public function getSecondKey(): ?string
    {
        return $this->getParameter('secondKey');
    }

    public function setSecondKey(?string $value): static
    {
        return $this->setParameter('secondKey', $value);
    }

    public function getEndpoint(): string
    {
        return rtrim($this->getParameter('endpoint') ?: ($this->getTestMode() ? self::TEST_ENDPOINT : self::LIVE_ENDPOINT), '/');
    }

    public function setEndpoint(?string $value): static
    {
        return $this->setParameter('endpoint', $value);
    }

    /** Forgets cached OAuth tokens (tests, or after the credentials changed). */
    public static function forgetTokens(): void
    {
        self::$tokens = [];
    }

    protected function accessToken(): string
    {
        if (! $this->getClientId() || ! $this->getClientSecret()) {
            throw new InvalidRequestException('PayU clientId and clientSecret are required');
        }

        $key = $this->getEndpoint().'|'.$this->getClientId();
        if (isset(self::$tokens[$key]) && self::$tokens[$key]['expires'] > time()) {
            return self::$tokens[$key]['token'];
        }

        $http = $this->httpClient->request(
            'POST',
            $this->getEndpoint().'/pl/standard/user/oauth/authorize',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'client_credentials', 'client_id' => $this->getClientId(), 'client_secret' => $this->getClientSecret()])
        );
        $body = json_decode((string) $http->getBody(), true);

        if (! is_array($body) || empty($body['access_token'])) {
            throw new InvalidResponseException("PayU OAuth failed (HTTP {$http->getStatusCode()}): ".($body['error_description'] ?? $body['error'] ?? 'invalid response'));
        }

        self::$tokens[$key] = ['token' => $body['access_token'], 'expires' => time() + max(60, (int) ($body['expires_in'] ?? 3600) - 60)];

        return $body['access_token'];
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    protected function call(string $method, string $path, ?array $json = null): ResponseInterface
    {
        $headers = ['Authorization' => 'Bearer '.$this->accessToken(), 'Accept' => 'application/json'];
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        $http = $this->httpClient->request($method, $this->getEndpoint().$path, $headers, $json === null ? null : json_encode($json));
        $raw  = (string) $http->getBody();
        $body = $raw === '' ? [] : json_decode($raw, true);

        if (! is_array($body)) {
            throw new InvalidResponseException("PayU {$method} {$path}: invalid response (HTTP {$http->getStatusCode()})");
        }

        return $this->response = $this->createResponse($body, $http->getStatusCode());
    }

    protected function orderId(): string
    {
        if (! $this->getTransactionReference()) {
            throw new InvalidRequestException('The transactionReference parameter (PayU orderId) is required');
        }

        return rawurlencode($this->getTransactionReference());
    }
}
