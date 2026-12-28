<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OAuth\Exception\ProfileViolationException;
use Sritterkh\OAuth\Jar\Jar;
use Sritterkh\OidcAuthentication\Configuration\AccessCondition;
use Sritterkh\OidcAuthentication\Configuration\AccessRules;
use Sritterkh\OidcAuthentication\Configuration\ContextProvisioning;
use Sritterkh\OidcAuthentication\Configuration\GroupMappingRule;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\ProviderType;
use Sritterkh\OidcAuthentication\Configuration\ProvisioningMode;
use Sritterkh\OidcAuthentication\Configuration\ProvisioningOptions;
use Sritterkh\OidcAuthentication\Environment\Typo3RequestObjectPublisher;
use Sritterkh\OidcAuthentication\Http\RequestObjects;

#[CoversClass(ProviderDefinition::class)]
#[CoversClass(ProvisioningOptions::class)]
#[CoversClass(GroupMappingRule::class)]
#[CoversClass(ContextProvisioning::class)]
#[CoversClass(AccessRules::class)]
#[CoversClass(AccessCondition::class)]
final class ProviderDefinitionTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return [
            'title' => 'Company login',
            'contexts' => ['frontend', 'backend'],
            'button_label' => 'Sign in with Company ID',
            'issuer' => 'https://id.example.com/realms/main',
            'client' => ['id' => 'typo3', 'authentication' => ['method' => 'auto', 'secret' => 'env://OIDC_SECRET']],
            'scopes' => ['profile', 'email'],
            'profiles' => ['oauth21'],
            'redirect_uris' => ['https://ignored.example/cb'],
            'provisioning' => [
                'mode' => 'link',
                'link_by_verified_email' => true,
                'frontend' => ['storage_pid' => '12', 'groups' => [1, '2']],
                'backend' => ['groups' => [3]],
                'claim_mapping' => ['email' => 'email', 'company' => 'org'],
                'group_mapping' => [['claim' => 'groups', 'value' => 'editors', 'backend_group' => 4, 'frontend_group' => 5]],
                'group_sync' => 'sync',
                'username_claim' => 'email',
            ],
            'backend' => ['required_acr' => ['phr']],
        ];
    }

    #[Test]
    public function itCombinesTypo3AndProtocolConfiguration(): void
    {
        $provider = ProviderDefinition::fromArray('company', self::config(), ProviderDefinition::SOURCE_YAML);

        self::assertSame('company', $provider->identifier);
        self::assertSame('Company login', $provider->title);
        self::assertSame('Sign in with Company ID', $provider->buttonLabel);
        self::assertTrue($provider->enabled);
        self::assertTrue($provider->isReadOnly());
        self::assertNull($provider->recordUid);
        self::assertTrue($provider->supports(LoginContext::Backend));
        self::assertSame(['phr'], $provider->backendRequiredAcr);
        self::assertSame('https://id.example.com/realms/main', $provider->issuer());

        // The shared values apply to both contexts.
        $options = $provider->provisioning;
        self::assertSame('email', $options->usernameClaim);
        foreach ([LoginContext::Frontend, LoginContext::Backend] as $context) {
            self::assertSame(ProvisioningMode::Link, $options->for($context)->mode);
            self::assertTrue($options->for($context)->linkByVerifiedEmail);
            self::assertSame(['email' => 'email', 'company' => 'org'], $options->for($context)->claimMapping);
            self::assertTrue($options->for($context)->synchronizeGroups);
            self::assertFalse($options->for($context)->access->isRestricted());
            self::assertCount(1, $options->for($context)->groupMapping);
        }
        self::assertSame(12, $options->frontend->storagePid);
        self::assertSame([1, 2], $options->frontend->groups);
        self::assertSame([3], $options->backend->groups);
        self::assertSame(0, $options->backend->storagePid);
        self::assertSame(5, $options->frontend->groupMapping[0]->group);
        self::assertSame(4, $options->backend->groupMapping[0]->group);
        self::assertTrue($options->backend->groupMapping[0]->matches(['groups' => ['editors', 'x']]));
        self::assertFalse($options->backend->groupMapping[0]->matches(['groups' => 'admins']));
        self::assertTrue($options->backend->groupMapping[0]->matches(['groups' => 'editors']));

        $rp = $provider->relyingPartyConfiguration('https://www.example.com/_oidcauthentication/company/callback');
        self::assertSame(['https://www.example.com/_oidcauthentication/company/callback'], $rp->client->redirectUris);
        self::assertSame('oidcauthentication-company', $rp->client->name);
        self::assertSame(['baseline', 'oauth21'], $rp->client->policy->profiles);
        self::assertSame([], $provider->relyingPartyConfiguration()->client->redirectUris, 'redirect URIs come from TYPO3 only');
    }

    #[Test]
    public function minimalConfigurationsHaveSecureDefaults(): void
    {
        $provider = ProviderDefinition::fromArray('minimal', ['issuer' => 'https://id.example.com', 'client' => ['id' => 'c']], ProviderDefinition::SOURCE_RECORD, 7);

        self::assertSame('minimal', $provider->title);
        self::assertSame('minimal', $provider->buttonLabel);
        self::assertSame([LoginContext::Frontend], $provider->contexts);
        self::assertFalse($provider->isReadOnly());
        self::assertSame(7, $provider->recordUid);
        self::assertSame(ProvisioningMode::CreateAndLink, $provider->provisioning->frontend->mode);
        self::assertSame(ProviderType::Generic, $provider->type);
        self::assertFalse($provider->accountActions);
        self::assertTrue(ProviderDefinition::fromArray('kc', ['type' => 'keycloak', 'issuer' => 'https://id.example.com', 'client' => ['id' => 'c']], ProviderDefinition::SOURCE_YAML)->accountActions);
        self::assertFalse(ProviderDefinition::fromArray('kc', ['type' => 'bare_id', 'account_actions' => false, 'issuer' => 'https://id.example.com', 'client' => ['id' => 'c']], ProviderDefinition::SOURCE_YAML)->accountActions);
        self::assertFalse($provider->provisioning->frontend->linkByVerifiedEmail);
        self::assertFalse($provider->provisioning->frontend->synchronizeGroups);
        self::assertSame('given_name', $provider->provisioning->backend->claimMapping['first_name']);
        self::assertTrue($provider->provisioning->backend->access->allows([]), 'without conditions, everybody may sign in');
    }

    #[Test]
    public function eachContextHasItsOwnAccessConditionsAndProvisioning(): void
    {
        $provider = ProviderDefinition::fromArray('split', [
            'issuer' => 'https://id.example.com',
            'client' => ['id' => 'c'],
            'contexts' => ['frontend', 'backend'],
            'provisioning' => [
                'mode' => 'create_and_link',
                'claim_mapping' => ['email' => 'email'],
                'group_mapping' => [['claim' => 'groups', 'value' => 'editors', 'backend_group' => 9]],
                'frontend' => ['storage_pid' => 12, 'access' => [['claim' => 'groups', 'value' => 'members']]],
                'backend' => [
                    'mode' => 'link',
                    'claim_mapping' => ['realName' => 'name'],
                    'group_mapping' => [['claim' => 'roles', 'value' => 'admin', 'group' => 4]],
                    'access' => ['match' => 'all', 'rules' => [['claim' => 'groups', 'value' => 'editors'], ['claim' => 'email_verified', 'value' => true], ['claim' => 'acr', 'value' => '*']]],
                ],
            ],
        ], ProviderDefinition::SOURCE_YAML);

        $frontend = $provider->provisioning->frontend;
        $backend = $provider->provisioning->backend;
        self::assertSame(ProvisioningMode::CreateAndLink, $frontend->mode);
        self::assertSame(ProvisioningMode::Link, $backend->mode, 'per-context values replace the shared ones');
        self::assertSame(['email' => 'email'], $frontend->claimMapping);
        self::assertSame(['realName' => 'name'], $backend->claimMapping);
        self::assertSame([4], array_map(static fn($rule): int => $rule->group, $backend->groupMapping), 'a per-context group mapping replaces the shared rules');
        self::assertSame([], $frontend->groupMapping);

        self::assertTrue($frontend->access->allows(['groups' => ['members', 'x']]));
        self::assertTrue($frontend->access->allows(['groups' => 'members']));
        self::assertFalse($frontend->access->allows(['groups' => ['editors']]));
        self::assertFalse($frontend->access->allows([]));

        self::assertTrue($backend->access->allows(['groups' => ['editors'], 'email_verified' => true, 'acr' => 'phr']));
        self::assertFalse($backend->access->allows(['groups' => ['editors'], 'email_verified' => false, 'acr' => 'phr']), 'all conditions must be met');
        self::assertFalse($backend->access->allows(['groups' => ['editors'], 'email_verified' => true, 'acr' => '']), '"*" requires a non-empty claim');
        self::assertTrue(new AccessCondition('level', '3')->matches(['level' => 3]), 'numbers are compared as text');
    }

    #[Test]
    public function fapiProvidersCombineDpopRequestObjectsAndMutualTls(): void
    {
        $provider = ProviderDefinition::fromArray('fapi', [
            'issuer' => 'https://id.example.com',
            'client' => ['id' => 'c', 'authentication' => ['method' => 'tls_client_auth']],
            'profiles' => ['fapi2-security'],
            'extensions' => ['jar' => ['key' => 'env://JAR_KEY'], 'dpop' => ['required' => true], 'mtls' => ['certificate' => '/keys/client.crt', 'key' => '/keys/client.key']],
        ], ProviderDefinition::SOURCE_RECORD);

        $configuration = $provider->relyingPartyConfiguration('https://www.example.com/callback')->client;
        self::assertTrue($configuration->hasExtension('jar'));
        self::assertTrue($configuration->hasExtension('dpop'));
        self::assertTrue($configuration->hasExtension('mtls'));
        self::assertContains('fapi2-security', $configuration->policy->profiles);
        self::assertTrue($configuration->policy->requirePushedAuthorizationRequests());
    }

    #[Test]
    public function requestObjectsCanBePassedByReference(): void
    {
        $config = ['issuer' => 'https://id.example.com', 'client' => ['id' => 'c', 'authentication' => ['method' => 'client_secret_basic', 'secret' => 'plain:a-secret-with-more-than-32-bytes-0123']]];
        $byReference = ProviderDefinition::fromArray('r', $config + ['extensions' => ['jar' => ['by_reference' => true]]], ProviderDefinition::SOURCE_YAML);
        $byValue = ProviderDefinition::fromArray('v', $config + ['extensions' => ['jar' => []]], ProviderDefinition::SOURCE_YAML);

        self::assertTrue($byReference->passesRequestObjectsByReference());
        self::assertFalse($byValue->passesRequestObjectsByReference());
        $jar = array_values(array_filter($byReference->relyingPartyConfiguration('https://www.example.com/_oidcauthentication/r/callback')->client->extensions, static fn($e): bool => $e instanceof Jar))[0] ?? null;
        self::assertInstanceOf(Jar::class, $jar);
        self::assertInstanceOf(Typo3RequestObjectPublisher::class, $jar->publisher);
        self::assertSame('https://www.example.com/_oidcauthentication/r/request-object?id=', RequestObjects::baseUrl('https://www.example.com/_oidcauthentication/r/callback'));
    }

    #[Test]
    public function mutualTlsNeedsCertificateAndKey(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('needs "certificate" and "key"');

        ProviderDefinition::fromArray('m', ['issuer' => 'https://id.example.com', 'client' => ['id' => 'c'], 'extensions' => ['mtls' => ['certificate' => '/keys/client.crt']]], ProviderDefinition::SOURCE_RECORD);
    }

    #[Test]
    public function fapiRejectsBearerTokens(): void
    {
        $this->expectException(ProfileViolationException::class);

        ProviderDefinition::fromArray('f', ['issuer' => 'https://id.example.com', 'client' => ['id' => 'c', 'authentication' => ['method' => 'private_key_jwt', 'key' => 'env://KEY']], 'profiles' => ['fapi2-security']], ProviderDefinition::SOURCE_RECORD);
    }

    #[Test]
    public function disabledProvidersStayDisabled(): void
    {
        self::assertFalse(ProviderDefinition::fromArray('off', ['enabled' => false, 'issuer' => 'https://id.example.com', 'client' => ['id' => 'c']], ProviderDefinition::SOURCE_RECORD)->enabled);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        $base = ['issuer' => 'https://id.example.com', 'client' => ['id' => 'c']];

        yield 'identifier with upper case' => ['Company', $base, 'must consist of lower-case letters'];
        yield 'identifier with slash' => ['a/b', $base, 'must consist of lower-case letters'];
        yield 'unknown context' => ['p', ['contexts' => ['api']] + $base, 'invalid context'];
        yield 'required acr not a list' => ['p', ['backend' => ['required_acr' => 'phr']] + $base, 'required_acr'];
        yield 'provisioning not an object' => ['p', ['provisioning' => 'create'] + $base, '"provisioning" of the provider'];
        yield 'unknown provisioning mode' => ['p', ['provisioning' => ['mode' => 'invite']] + $base, '"provisioning.frontend.mode"'];
        yield 'protected field' => ['p', ['provisioning' => ['claim_mapping' => ['admin' => 'is_admin']]] + $base, 'cannot be set from claims'];
        yield 'invalid field name' => ['p', ['provisioning' => ['claim_mapping' => ['first name' => 'given_name']]] + $base, 'cannot be set from claims'];
        yield 'claim mapping not strings' => ['p', ['provisioning' => ['claim_mapping' => ['email' => 1]]] + $base, 'must map user fields'];
        yield 'group rule incomplete' => ['p', ['provisioning' => ['group_mapping' => [['claim' => 'groups']]]] + $base, 'needs "claim" and "value"'];
        yield 'group not positive' => ['p', ['provisioning' => ['group_mapping' => [['claim' => 'g', 'value' => 'v', 'backend_group' => 0]]]] + $base, 'positive integer'];
        yield 'groups not a list' => ['p', ['provisioning' => ['frontend' => ['groups' => 'all']]] + $base, 'list of group IDs'];
        yield 'frontend not an object' => ['p', ['provisioning' => ['frontend' => 'x']] + $base, '"provisioning.frontend" must be an object'];
        yield 'storage pid negative' => ['p', ['provisioning' => ['frontend' => ['storage_pid' => -1]]] + $base, 'non-negative'];
        yield 'access not a list' => ['p', ['provisioning' => ['backend' => ['access' => 'editors']]] + $base, '"provisioning.backend.access"'];
        yield 'access rule incomplete' => ['p', ['provisioning' => ['backend' => ['access' => [['claim' => 'groups']]]]] + $base, 'needs "claim" and "value"'];
        yield 'access match unknown' => ['p', ['provisioning' => ['backend' => ['access' => ['match' => 'some', 'rules' => []]]]] + $base, '"access.match"'];
        yield 'context group rule incomplete' => ['p', ['provisioning' => ['backend' => ['group_mapping' => [['claim' => 'g', 'value' => 'v']]]]] + $base, 'positive integer'];
        yield 'context group mapping not a list' => ['p', ['provisioning' => ['backend' => ['group_mapping' => 'x']]] + $base, 'must be a list of rules'];
        yield 'shared group mapping not a list' => ['p', ['provisioning' => ['group_mapping' => 'x']] + $base, 'must be a list of rules'];
        yield 'unknown type' => ['p', ['type' => 'okta'] + $base, 'unknown type'];
        yield 'account actions not boolean' => ['p', ['account_actions' => 'yes'] + $base, '"account_actions"'];
        yield 'protocol invalid' => ['p', ['issuer' => 'https://id.example.com'], '"client" of the client'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[Test]
    #[DataProvider('invalidConfigurations')]
    public function invalidConfigurationsAreRejected(string $identifier, array $config, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);

        ProviderDefinition::fromArray($identifier, $config, ProviderDefinition::SOURCE_YAML);
    }
}
