<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Message\ResponseInterface;

/** `POST /api/v2_1/orders/{orderId}/refunds`: without an amount PayU refunds the whole order; `transactionId` → extRefundId. */
class RefundRequest extends AbstractRequest
{
    public function getData(): array
    {
        return [
            'orderId' => $this->orderId(),
            'refund'  => array_filter([
                'description' => $this->getDescription() ?: 'Refund',
                'amount'      => $this->getAmount() === null ? null : (string) $this->getAmountInteger(),
                'extRefundId' => $this->getTransactionId(),
            ], fn ($value) => $value !== null && $value !== ''),
        ];
    }

    public function sendData($data): ResponseInterface
    {
        return $this->call('POST', '/api/v2_1/orders/'.$data['orderId'].'/refunds', ['refund' => $data['refund']]);
    }

    protected function createResponse(array $data, int $status): ResponseInterface
    {
        return new Response($this, $data);
    }
}
