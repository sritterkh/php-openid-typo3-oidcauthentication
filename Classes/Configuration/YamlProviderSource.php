<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\OAuth\Exception\ConfigurationException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;

/**
 * Read-only providers defined as code in a YAML file (default: config/system/oidcauthentication.yaml).
 *
 *     providers:
 *       company:
 *         title: Company login
 *         contexts: [frontend, backend]
 *         issuer: https://id.example.com/realms/main
 *         client: { id: typo3, authentication: { method: auto, secret: 'env://OIDC_SECRET' } }
 */
final class YamlProviderSource implements ProviderSource
{
    public const DEFAULT_FILE = 'config/system/oidcauthentication.yaml';

    public function __construct(private readonly ExtensionConfiguration $extensionConfiguration) {}

    public function name(): string
    {
        return ProviderDefinition::SOURCE_YAML;
    }

    public function file(): string
    {
        $configured = $this->extensionConfiguration->get('oidcauthentication', 'providersFile');
        $file = \is_string($configured) && $configured !== '' ? $configured : self::DEFAULT_FILE;

        return str_starts_with($file, '/') ? $file : Environment::getProjectPath() . '/' . $file;
    }

    /**
     * @throws ConfigurationException if the file exists but is invalid
     */
    public function providers(): iterable
    {
        $file = $this->file();
        if (!is_file($file)) {
            return;
        }

        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException $e) {
            throw ConfigurationException::invalid(\sprintf('The provider file "%s" is not valid YAML: %s', $file, $e->getMessage()));
        }

        $providers = \is_array($data) ? ($data['providers'] ?? []) : [];
        if (!\is_array($providers)) {
            throw ConfigurationException::invalid(\sprintf('"providers" in "%s" must be a map of provider identifiers.', $file));
        }

        foreach ($providers as $identifier => $config) {
            if (!\is_array($config)) {
                throw ConfigurationException::invalid(\sprintf('The provider "%s" in "%s" must be a map.', $identifier, $file));
            }
            /** @var array<string, mixed> $config */
            yield (string) $identifier => ['config' => $config, 'uid' => null];
        }
    }
}
