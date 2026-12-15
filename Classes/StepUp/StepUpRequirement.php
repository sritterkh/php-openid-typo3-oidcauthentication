<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\StepUp;

use InvalidArgumentException;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use Sritterkh\OpenIdConnect\Request\Prompt;

/**
 * What an action needs from the session's authentication: one of the given acr values (e.g. "phr" for a
 * phishing-resistant method) and/or an authentication not older than the given number of seconds.
 */
final class StepUpRequirement
{
    /**
     * @param list<string> $acr
     */
    public function __construct(
        public readonly array $acr = [],
        public readonly ?int $maxAge = null,
    ) {
        foreach ($acr as $value) {
            if (preg_match('/^[A-Za-z0-9:._\/-]{1,128}$/', $value) !== 1) {
                throw new InvalidArgumentException('Invalid acr value.', 1765800001);
            }
        }
        if ($maxAge !== null && ($maxAge < 0 || $maxAge > 86400)) {
            throw new InvalidArgumentException('max_age must be between 0 and 86400 seconds.', 1765800002);
        }
    }

    /**
     * A fresh authentication within the given number of seconds, e.g. before changing sensitive data.
     */
    public static function recentAuthentication(int $seconds = 300): self
    {
        return new self([], $seconds);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query): ?self
    {
        $acr = \is_string($query['acr'] ?? null) && $query['acr'] !== '' ? explode(' ', $query['acr']) : [];
        $maxAge = $query['max_age'] ?? null;
        if ($maxAge !== null && (!\is_string($maxAge) || !ctype_digit($maxAge))) {
            return null;
        }

        try {
            return new self(array_values(array_filter($acr, static fn(string $value): bool => $value !== '')), $maxAge !== null ? (int) $maxAge : null);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter(['acr' => implode(' ', $this->acr), 'max_age' => $this->maxAge !== null ? (string) $this->maxAge : ''], static fn(string $value): bool => $value !== '');
    }

    public function authenticationRequest(): AuthenticationRequest
    {
        $request = new AuthenticationRequest();
        if ($this->acr !== []) {
            $request = $request->withRequiredAcr(...$this->acr);
        }

        // Without a maximum age, the user is asked to authenticate again in any case.
        return $this->maxAge !== null ? $request->withMaxAge($this->maxAge) : $request->withPrompt(Prompt::Login);
    }
}
