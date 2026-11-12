<?php

namespace Omnipay\PayURest\Message;

use Omnipay\Common\Message\NotificationInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The notification PayU POSTs to notifyUrl: JSON body `{order: {...}, properties: [...]}` and header
 * `OpenPayu-Signature: sender=checkout;signature=…;algorithm=MD5;content=DOCUMENT`, where signature = hash(raw body . second key).
 * Answer HTTP 200 to stop PayU's retries; the same notification can arrive more than once.
 */
class Notification implements NotificationInterface
{
    use OrderStatus;

    /** @var array<string, mixed> */
    private array $data;

    public function __construct(private Request $request, private string $secondKey)
    {
        $this->data = json_decode((string) $request->getContent(), true) ?: [];
    }

    protected function order(): array
    {
        return $this->data['order'] ?? [];
    }

    public function getData(): array
    {
        return $this->data;
    }

    /** True only when the body is signed with the second key (MD5, or SHA-256 when PayU says so). */
    public function isValid(): bool
    {
        $header = (string) ($this->request->headers->get('OpenPayu-Signature') ?? $this->request->headers->get('X-OpenPayU-Signature') ?? '');
        parse_str(str_replace(';', '&', $header), $parts);
        $signature = (string) ($parts['signature'] ?? '');
        $algorithm = strtolower(str_replace('-', '', (string) ($parts['algorithm'] ?? 'MD5')));

        if ($signature === '' || $this->secondKey === '' || ! in_array($algorithm, ['md5', 'sha256'], true)) {
            return false;
        }

        return hash_equals(hash($algorithm, $this->request->getContent().$this->secondKey), strtolower($signature));
    }

    public function getTransactionStatus(): string
    {
        return match (true) {
            ! $this->isValid()   => NotificationInterface::STATUS_FAILED,
            $this->isPaid()      => NotificationInterface::STATUS_COMPLETED,
            $this->isCancelled() => NotificationInterface::STATUS_FAILED,
            default              => NotificationInterface::STATUS_PENDING,
        };
    }

    public function getMessage(): ?string
    {
        return $this->isValid() ? $this->getOrderStatus() : 'Invalid PayU signature';
    }
}
