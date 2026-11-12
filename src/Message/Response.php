<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Message\AbstractResponse;

/** API answer with PayU's `status` block: successful when statusCode is SUCCESS. */
class Response extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        return $this->getCode() === 'SUCCESS';
    }

    /** PayU statusCode, e.g. SUCCESS, ERROR_VALUE_INVALID, DATA_NOT_FOUND. */
    public function getCode(): ?string
    {
        return $this->data['status']['statusCode'] ?? null;
    }

    public function getMessage(): ?string
    {
        return $this->data['status']['statusDesc'] ?? $this->data['status']['codeLiteral'] ?? $this->getCode();
    }

    public function getTransactionReference(): ?string
    {
        return $this->data['orderId'] ?? $this->request->getTransactionReference();
    }
}
