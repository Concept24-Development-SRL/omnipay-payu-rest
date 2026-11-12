<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Message\ResponseInterface;

/** `GET /api/v2_1/orders/{orderId}` for the PayU orderId (`transactionReference`). */
class StatusRequest extends AbstractRequest
{
    public function getData(): array
    {
        return ['orderId' => $this->orderId()];
    }

    public function sendData($data): ResponseInterface
    {
        return $this->call('GET', '/api/v2_1/orders/'.$data['orderId']);
    }

    protected function createResponse(array $data, int $status): ResponseInterface
    {
        return new StatusResponse($this, $data);
    }
}
