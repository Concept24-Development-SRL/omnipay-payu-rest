<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Message\RedirectResponseInterface;

/** Order created: the client is sent to redirectUri; orderId is the PayU reference to keep. */
class RedirectResponse extends Response implements RedirectResponseInterface
{
    public function isSuccessful(): bool
    {
        return false;
    }

    public function isRedirect(): bool
    {
        return parent::isSuccessful() && ! empty($this->data['redirectUri']);
    }

    public function getRedirectUrl(): ?string
    {
        return $this->data['redirectUri'] ?? null;
    }

    public function getRedirectMethod(): string
    {
        return 'GET';
    }

    public function getRedirectData(): array
    {
        return [];
    }

    public function getTransactionId(): ?string
    {
        return $this->data['extOrderId'] ?? null;
    }
}
