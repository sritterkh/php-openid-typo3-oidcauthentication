<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

/**
 * What TYPO3 remembers about a transaction besides the protocol data: why it was started and where to go afterwards.
 */
final class PendingTransaction
{
    public function __construct(
        public readonly Purpose $purpose,
        public readonly string $returnUrl,
        public readonly ?string $action = null,
    ) {}

    /**
     * @return array{purpose: string, return_url: string, action: string|null}
     */
    public function toArray(): array
    {
        return ['purpose' => $this->purpose->value, 'return_url' => $this->returnUrl, 'action' => $this->action];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $purpose = Purpose::tryFrom(\is_string($data['purpose'] ?? null) ? $data['purpose'] : '');
        $returnUrl = $data['return_url'] ?? null;
        $action = $data['action'] ?? null;
        if ($purpose === null || !\is_string($returnUrl) || ($action !== null && !\is_string($action))) {
            return null;
        }

        return new self($purpose, $returnUrl, $action);
    }
}
