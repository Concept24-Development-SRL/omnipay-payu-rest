<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Message\ResponseInterface;

/**
 * `POST /api/v2_1/orders`. Amounts in minor units (122.89 RON → 12289); `transactionId` becomes `extOrderId` and must be
 * unique within the POS; `returnUrl` is PayU's continueUrl, `notifyUrl` receives the signed notifications.
 * Without `products`, one line with the description and the total amount is sent.
 */
class PurchaseRequest extends AbstractRequest
{
    /** @return array{email?: string, firstName?: string, lastName?: string, phone?: string, language?: string}|null */
    public function getBuyer(): ?array
    {
        return $this->getParameter('buyer');
    }

    /**
     * @param  array{email?: string, firstName?: string, lastName?: string, phone?: string, language?: string}|null  $value
     */
    public function setBuyer(?array $value): static
    {
        return $this->setParameter('buyer', $value);
    }

    /** @return list<array{name: string, unitPrice: string|int, quantity: string|int}>|null */
    public function getProducts(): ?array
    {
        return $this->getParameter('products');
    }

    /**
     * @param  list<array{name: string, unitPrice: string|int, quantity: string|int}>|null  $value
     */
    public function setProducts(?array $value): static
    {
        return $this->setParameter('products', $value);
    }

    /** Payment page language (ro, en…). */
    public function getLanguage(): ?string
    {
        return $this->getParameter('language');
    }

    public function setLanguage(?string $value): static
    {
        return $this->setParameter('language', $value);
    }

    /** Seconds the order stays payable (PayU default: 1 day). */
    public function getValidityTime(): ?int
    {
        return $this->getParameter('validityTime');
    }

    public function setValidityTime(?int $value): static
    {
        return $this->setParameter('validityTime', $value);
    }

    public function getData(): array
    {
        $this->validate('amount', 'currency', 'description', 'returnUrl');
        if (! $this->getPosId()) {
            throw new InvalidRequestException('PayU posId is required');
        }

        $amount = (string) $this->getAmountInteger();
        $buyer  = array_filter(($this->getBuyer() ?? []) + ['language' => $this->getLanguage()]);

        return array_filter([
            'notifyUrl'     => $this->getNotifyUrl(),
            'continueUrl'   => $this->getReturnUrl(),
            'customerIp'    => $this->getClientIp() ?: '127.0.0.1',
            'merchantPosId' => $this->getPosId(),
            'description'   => $this->getDescription(),
            'currencyCode'  => $this->getCurrency(),
            'totalAmount'   => $amount,
            'extOrderId'    => $this->getTransactionId(),
            'validityTime'  => $this->getValidityTime() ? (string) $this->getValidityTime() : null,
            'buyer'         => $buyer ?: null,
            'products'      => $this->getProducts() ?? [['name' => $this->getDescription(), 'unitPrice' => $amount, 'quantity' => '1']],
        ], fn ($value) => $value !== null && $value !== '');
    }

    public function sendData($data): ResponseInterface
    {
        return $this->call('POST', '/api/v2_1/orders', $data);
    }

    protected function createResponse(array $data, int $status): ResponseInterface
    {
        return new RedirectResponse($this, $data);
    }
}
