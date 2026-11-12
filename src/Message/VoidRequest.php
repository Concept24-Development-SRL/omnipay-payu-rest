<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Message\ResponseInterface;

/** `DELETE /api/v2_1/orders/{orderId}`: cancels an order PayU is still processing. */
class VoidRequest extends AbstractRequest
{
    public function getData(): array
    {
        return ['orderId' => $this->orderId()];
    }

    public function sendData($data): ResponseInterface
    {
        return $this->call('DELETE', '/api/v2_1/orders/'.$data['orderId']);
    }

    protected function createResponse(array $data, int $status): ResponseInterface
    {
        return new Response($this, $data);
    }
}
