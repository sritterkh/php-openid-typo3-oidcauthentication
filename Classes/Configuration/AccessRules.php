<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * Who may sign in to a context (frontend or backend): all users of the provider, or only those whose claims meet any
 * or all of the conditions, e.g. "groups" contains "editors".
 *
 * Array schema: {"match": "any", "rules": [{"claim": "groups", "value": "editors"}]}, or just the list of rules
 * (any of them).
 */
final class AccessRules
{
    public const MATCH_ANY = 'any';
    public const MATCH_ALL = 'all';

    /**
     * @param list<AccessCondition> $conditions
     */
    public function __construct(
        public readonly array $conditions = [],
        public readonly string $match = self::MATCH_ANY,
    ) {
        if (!\in_array($match, [self::MATCH_ANY, self::MATCH_ALL], true)) {
            throw ConfigurationException::invalid('"access.match" must be "any" or "all".');
        }
    }

    /**
     * @throws ConfigurationException
     */
    public static function fromArray(mixed $config, string $key): self
    {
        if ($config === null || $config === []) {
            return new self();
        }
        if (!\is_array($config)) {
            throw ConfigurationException::invalid(\sprintf('"%s" must be a list of rules or an object with "match" and "rules".', $key));
        }
        $rules = array_is_list($config) ? $config : ($config['rules'] ?? []);
        $match = array_is_list($config) ? self::MATCH_ANY : ($config['match'] ?? self::MATCH_ANY);
        if (!\is_array($rules) || !\is_string($match)) {
            throw ConfigurationException::invalid(\sprintf('"%s" must be a list of rules or an object with "match" and "rules".', $key));
        }

        $conditions = [];
        foreach ($rules as $rule) {
            $value = \is_array($rule) ? ($rule['value'] ?? null) : null;
            if (\is_bool($value) || \is_int($value)) {
                $value = \is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            }
            if (!\is_array($rule) || !\is_string($rule['claim'] ?? null) || $rule['claim'] === '' || !\is_string($value) || $value === '') {
                throw ConfigurationException::invalid(\sprintf('Every rule of "%s" needs "claim" and "value".', $key));
            }
            $conditions[] = new AccessCondition($rule['claim'], $value);
        }

        return new self($conditions, $match);
    }

    /**
     * Whether a user with these claims may sign in. Without conditions, everybody may.
     *
     * @param array<string, mixed> $claims
     */
    public function allows(array $claims): bool
    {
        if ($this->conditions === []) {
            return true;
        }
        $matches = array_map(static fn(AccessCondition $condition): bool => $condition->matches($claims), $this->conditions);

        return $this->match === self::MATCH_ALL ? !\in_array(false, $matches, true) : \in_array(true, $matches, true);
    }

    public function isRestricted(): bool
    {
        return $this->conditions !== [];
    }
}
