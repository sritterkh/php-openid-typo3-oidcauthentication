# OIDC Authentication for TYPO3

OpenID Connect login for TYPO3 frontend and backend users. Providers come from backend records or from YAML; pushed
authorization requests and security profiles are supported.

[![CI](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml)
[![Coverage](https://codecov.io/gh/sritterkh/php-openid/graph/badge.svg?flag=typo3-oidcauthentication)](https://codecov.io/gh/sritterkh/php-openid?flags[0]=typo3-oidcauthentication)
[![TYPO3 13](https://img.shields.io/badge/TYPO3-13%20LTS-orange.svg?logo=typo3)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg?logo=typo3)](https://get.typo3.org/version/14)
[![Packagist Version](https://img.shields.io/packagist/v/sritterkh/typo3-oidcauthentication.svg)](https://packagist.org/packages/sritterkh/typo3-oidcauthentication)
[![TER](https://img.shields.io/badge/TER-oidcauthentication-orange.svg)](https://extensions.typo3.org/extension/oidcauthentication)
[![Documentation](https://img.shields.io/badge/docs-docs.typo3.org-orange.svg)](https://docs.typo3.org/p/sritterkh/typo3-oidcauthentication/main/en-us/)
[![License](https://img.shields.io/packagist/l/sritterkh/typo3-oidcauthentication.svg)](LICENSE)

Part of [php-openid](https://github.com/sritterkh/php-openid). Extension key: `oidcauthentication`.

> [!NOTE]
> This is a read-only split of the php-openid monorepository. Please open issues and pull requests
> [there](https://github.com/sritterkh/php-openid).

## Installation

```bash
composer require sritterkh/typo3-oidcauthentication
```

Without Composer, install the extension `oidcauthentication` from the
[TYPO3 Extension Repository](https://extensions.typo3.org/extension/oidcauthentication). The manual is on
[docs.typo3.org](https://docs.typo3.org/p/sritterkh/typo3-oidcauthentication/main/en-us/).

## Backend module

**System › OpenID Connect** (administrators):

- all providers from records and YAML, with warnings for invalid providers and the risk of being locked out
- a section about Bare.ID, a managed identity platform supported by this extension (hide it with the extension setting
  `showBareIdPromotion`)
- *Add provider* with presets for Keycloak, Microsoft Entra ID, Google, AD FS, Auth0, any other OpenID Provider and Bare.ID
- per provider: the redirect URIs to register, a connection test (discovery and metadata validation), the negotiated
  configuration (client authentication, PAR, PKCE, RFC 9207, signature algorithms), the security grade with
  findings and recommendations, and the public client keys for `private_key_jwt`

Client secrets, key passphrases and pasted private keys are encrypted when saved (key derived from the TYPO3
encryption key); references such as `env://OIDC_CLIENT_SECRET` or `file:///run/secrets/oidc` are stored as they are.

For deployment pipelines:

```bash
vendor/bin/typo3 oidcauthentication:assess --min-grade=B   # fails if a provider is unreachable or graded worse than B
```

## Providers as code

Besides provider records maintained in the backend, providers can be defined in `config/system/oidcauthentication.yaml`:

```yaml
providers:
  company:
    title: Company login
    contexts: [frontend, backend]
    issuer: https://id.example.com/realms/main
    client:
      id: typo3
      authentication: { method: auto, secret: 'env://OIDC_CLIENT_SECRET' }
    scopes: [profile, email]
    profiles: [oauth21]
    provisioning:
      mode: create_and_link
      frontend: { storage_pid: 12, groups: [1] }
      backend:
        groups: [2]
        access: [{ claim: groups, value: editors }]   # who may enter the backend
        group_mapping:
          - { claim: groups, value: admins, group: 4 }
    backend:
      required_acr: [phr]
```

Frontend and backend users are configured separately: access conditions (claims a user must have, e.g. a group),
creating or only linking users, groups, field and group mapping. In provider records these are called user mappings
(at most one for frontend and one for backend users), and a provider is only offered where it has a mapping.

## Protocol options

Most options are fields of the provider record; YAML providers take the full array schema of
`sritterkh/openid-connect`. The reference is in [Documentation/Configuration/Providers.rst](Documentation/Configuration/Providers.rst).

| Feature | Provider record | YAML |
|---|---|---|
| Client authentication | *Client authentication* (*Automatic* negotiates) with client secret, client key or client certificate | `client.authentication.method`, `secret`, `key`, `key_passphrase` |
| Mutual TLS (client certificate, certificate-bound tokens) | *Client certificate*; *Sender-constrained tokens*: Mutual TLS | `extensions.mtls`: `certificate`, `key`, `passphrase` |
| Pushed authorization requests | *Pushed authorization requests (PAR)* | `settings.pushed_authorization_requests`; YAML only: `settings.require_pushed_authorization_requests` |
| Signed request objects | *Signed request objects (JAR)*: signed, or signed by reference | `extensions.jar`: `key`, `key_passphrase`, `algorithm`, `by_reference` |
| DPoP | *Sender-constrained tokens*: DPoP, required or when the provider supports it | `extensions.dpop`: `required` |
| Issuer identification (RFC 9207) | automatic | YAML only: `settings.require_issuer_parameter: true` |
| Security profiles | *Security profiles*: OAuth 2.1, FAPI 2.0, Legacy | `profiles: [oauth21]`, `fapi2-security`, `legacy` |
| Encrypted ID tokens and UserInfo | – | YAML only: `openid_connect.id_token_decryption`: `key`, `key_passphrase`, `algorithms`, `content_algorithms` |
| Authentication age and strength | *Maximum authentication age*; *Required authentication strength* of the backend mapping | `openid_connect.default_max_age`, `backend.required_acr: [phr]` |

All features with their specifications and conformance tests: [features](https://sritterkh.github.io/php-openid/features/).

## Frontend login

Add the site set **OIDC Authentication: OpenID Connect frontend login** (`oidcauthentication/frontend`) to a site. Its endpoints live below
the base of the site's default language, in a path segment that defaults to `_oidcauthentication`. It can be changed
globally (extension setting `frontendPathSegment`) and per site (site setting `oidcauthentication.frontend.pathSegment`):

| Endpoint | Purpose |
|---|---|
| `_oidcauthentication/{provider}/login?return_url=/account` | Starts the login (`&register=1` asks the provider for sign-up) |
| `_oidcauthentication/{provider}/callback` | The redirect URI to register at the provider (one per site, for all purposes) |
| `_oidcauthentication/{provider}/initiate` | Login initiated by the provider (`initiate_login_uri`) |
| `_oidcauthentication/{provider}/stepup?acr=phr&max_age=300&return_url=…` | Step-up for the signed-in user |
| `_oidcauthentication/{provider}/action?name=UPDATE_PASSWORD&return_url=…` | Account action for the signed-in user |
| `_oidcauthentication/{provider}/logout?return_url=…` | Logout here and at the provider (RP-initiated logout) |
| `_oidcauthentication/{provider}/logged-out` | Post-logout redirect URI to register |
| `_oidcauthentication/{provider}/backchannel-logout` | Back-channel logout URI to register |
| `_oidcauthentication/{provider}/frontchannel-logout` | Front-channel logout URI to register |

Several providers can be offered on one site. The content element **Login with OpenID Connect** shows their buttons,
and for signed-in users the account actions and a logout link. For your own markup:

```html
<oidcauthentication:loginProviders as="providers" returnUrl="/account">
    <f:for each="{providers}" as="provider">
        <a href="{provider.url}" class="btn btn-{provider.type}">{provider.label}</a>
    </f:for>
</oidcauthentication:loginProviders>
```

After a failed login, users return with `oidcauthentication_error=<code>` (e.g. `user_not_linked`, `user_disabled`,
`protocol.access_denied`) for a message on the target page. The setting `oidcauthentication.frontend.providers` limits a site
to some providers.

Under the hood, the callback validates the whole response (state, PKCE, issuer, ID token, nonce) before it hands the
result to TYPO3's own login, which then creates the session. That leaves no room for session fixation, and no password
is involved. Pending logins are kept in an encrypted, HttpOnly, SameSite=Lax cookie.

## Backend login

Providers with the context `backend` show up on TYPO3's login screen as *Single sign-on*. Register
`https://<host>/typo3/oidcauthentication/<provider>/callback` as redirect URI. After the provider's response is validated,
TYPO3's own backend login takes over: rate limiting, multi-factor authentication configured in TYPO3, and session
handling apply as usual. Users created through OpenID Connect are never administrators.

- `backend.required_acr`: require an authentication strength, e.g. `[phr]` for phishing-resistant methods
  (security keys, passkeys); backend logins without it are refused.
- Extension setting *Backend password login*: `allowed` (default), `groups` (members of backend groups marked
  "Require OpenID Connect login", also through subgroups, can no longer use passwords) or `disabled` (password logins
  are refused for everyone, and the password form is removed).

> [!CAUTION]
> With password login disabled, make sure a working backend provider exists. In an emergency, set
> `$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['oidcauthentication']['backendPasswordLogin'] = 'allowed'` in
> `config/system/additional.php`.

## Logout

- RP-initiated logout: the logout link of the content element (and `StepUp::logoutUrl()`) ends the TYPO3 session,
  then the session at the provider, and sends the user back to the return URL.
- Back-channel and front-channel logout: if the user logs out at the provider or in another application, the provider
  notifies TYPO3 and the matching frontend and backend sessions end with their next request. Sessions are matched by
  the provider's session ID (`sid`) or the subject, recorded in `tx_oidcauthentication_session` (hashes only).

The module lists all URIs to register. Backend-only providers use
`https://<host>/typo3/oidcauthentication/<provider>/backchannel-logout`.

## Step-up for sensitive actions

Extensions can require a stronger or more recent authentication than the session has, for example a security key
before bank details are changed. The provider of the session is asked to authenticate the same user again, and the
result only counts for the session if issuer and subject match.

```php
use Sritterkh\OpenIdConnect\Request\EapAcr;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;

public function __construct(private readonly StepUp $stepUp) {}

$requirement = new StepUpRequirement(acr: [EapAcr::PHISHING_RESISTANT], maxAge: 600);
if (!$this->stepUp->isSatisfied($request, $requirement)) {
    return new RedirectResponse($this->stepUp->url($request, $requirement, (string) $request->getUri()));
}
```

In Fluid: `{oidcauthentication:stepUp.satisfied(acr: 'phr', maxAge: 600)}` and `{oidcauthentication:stepUp.url(acr: 'phr')}`.
This works in the frontend and the backend. `$stepUp->state($request)` tells how the user authenticated (`acr`, `amr`,
`auth_time`).

## Account actions (Bare.ID, Keycloak)

For providers of type `bare_id` or `keycloak`, signed-in users can be sent to the provider to change their password,
add a passkey, set up an authenticator app and more (Keycloak application-initiated actions, `kc_action`):

```html
<f:variable name="url" value="{oidcauthentication:account.actionUrl(name: 'UPDATE_PASSWORD')}" />
<f:if condition="{url}"><a href="{url}">Change password</a></f:if>
```

Afterwards, the return URL receives `oidcauthentication_action` and `oidcauthentication_action_status` (`success`, `cancelled`,
`error`). Common actions: `UPDATE_PASSWORD`, `CONFIGURE_TOTP`, `webauthn-register`, `webauthn-register-passwordless`,
`UPDATE_PROFILE`, `UPDATE_EMAIL`, `delete_account`; which ones are available depends on the realm.

### Users

Users are identified by issuer and subject, never by e-mail address alone. Per provider:

- `mode`: `create_and_link` (default), `create` or `link` (only users linked before can log in)
- `link_by_verified_email`: link an existing user with the same verified e-mail address on first login (off by default;
  enable only for providers that verify addresses and whose users you trust)
- `claim_mapping`: user fields from claims, updated on every login; privilege fields (`admin`, `usergroup`, `password`,
  …) can never be set from claims
- `group_mapping` with `group_sync: sync`: groups from claims, removed again when no longer granted

## License

MIT, see [LICENSE](LICENSE).

The product icons in `Resources/Public/Icons/Providers` (Microsoft Entra ID, Active Directory, Google, Keycloak,
Auth0, OpenID, Bare.ID) are trademarks of their respective owners. They only identify the providers and are not covered by the
MIT license; observe the owners' brand guidelines.
