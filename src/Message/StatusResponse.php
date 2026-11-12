<?php

namespace Omnipay\PayURest\Message;

/** `GET /api/v2_1/orders/{orderId}`: the order is the first entry of `orders`. */
class StatusResponse extends Response
{
    use OrderStatus;

    protected function order(): array
    {
        return $this->data['orders'][0] ?? [];
    }

    /** Successful = the order is paid (COMPLETED); see isPending() / isCancelled() for the rest. */
    public function isSuccessful(): bool
    {
        return parent::isSuccessful() && $this->isPaid();
    }

    /** PayU transaction id (`PAYMENT_ID` in `properties`), once a payment was made. */
    public function getPaymentId(): ?string
    {
        foreach ($this->data['properties'] ?? [] as $property) {
            if (($property['name'] ?? null) === 'PAYMENT_ID') {
                return (string) $property['value'];
            }
        }

        return null;
    }
}
