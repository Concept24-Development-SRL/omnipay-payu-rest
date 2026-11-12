<?php

namespace Omnipay\PayURest\Message;

/**
 * Reads a PayU order (from GET /orders/{id} or from a notification). Statuses: NEW, PENDING, WAITING_FOR_CONFIRMATION
 * (auto-receive off, waiting for capture), COMPLETED (paid), CANCELED (not charged).
 */
trait OrderStatus
{
    /** @return array<string, mixed> */
    abstract protected function order(): array;

    public function getOrderStatus(): ?string
    {
        return $this->order()['status'] ?? null;
    }

    public function isPaid(): bool
    {
        return $this->getOrderStatus() === 'COMPLETED';
    }

    public function isPending(): bool
    {
        return in_array($this->getOrderStatus(), ['NEW', 'PENDING', 'WAITING_FOR_CONFIRMATION'], true);
    }

    public function isCancelled(): bool
    {
        return in_array($this->getOrderStatus(), ['CANCELED', 'REJECTED'], true);
    }

    /** PayU orderId. */
    public function getTransactionReference(): ?string
    {
        return $this->order()['orderId'] ?? null;
    }

    /** extOrderId sent at purchase. */
    public function getTransactionId(): ?string
    {
        return $this->order()['extOrderId'] ?? null;
    }

    /** Total in minor units. */
    public function getAmountInteger(): ?int
    {
        return isset($this->order()['totalAmount']) ? (int) $this->order()['totalAmount'] : null;
    }

    public function getCurrency(): ?string
    {
        return $this->order()['currencyCode'] ?? null;
    }

    /** Payment method type: PBL, CARD_TOKEN, INSTALLMENTS… */
    public function getPayMethod(): ?string
    {
        return $this->order()['payMethod']['type'] ?? null;
    }
}
