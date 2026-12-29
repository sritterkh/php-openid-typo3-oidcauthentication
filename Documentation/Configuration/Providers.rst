..  _configuration-providers:

=================
Provider options
=================

A complete example of :file:`config/system/oidcauthentication.yaml`:

..  code-block:: yaml
    :caption: config/system/oidcauthentication.yaml

    providers:
      company:
        type: bare_id
        title: Company login
        button_label: Sign in with Company ID
        contexts: [frontend, backend]
        issuer: https://id.example.com/realms/main
        client:
          id: typo3
          authentication:
            method: auto
            secret: 'env://OIDC_CLIENT_SECRET'
        scopes: [profile, email]
        profiles: [oauth21]
        provisioning:
          mode: create_and_link
          claim_mapping:
            email: email
            first_name: given_name
          frontend:
            storage_pid: 12
            groups: [1]
          backend:
            mode: link
            groups: [2]
            access:
              - { claim: groups, value: editors }
            group_mapping:
              - { claim: groups, value: admins, group: 4 }
            group_sync: sync
        backend:
          required_acr: [phr]

The key below `providers` is the provider's identifier: lower-case letters,
digits, `-` and `_`. It is part of the endpoint URLs.

..  _configuration-providers-general:

General
=======

..  confval:: type
    :name: provider-type
    :type: string
    :default: generic

    The product: `generic`, `keycloak`, `entra_id`, `google`, `adfs`,
    `auth0` or `bare_id`. Selects the icon and enables product features such as
    :ref:`account actions <developer-account-actions>`.

..  confval:: title
    :name: provider-title
    :type: string
    :default: the identifier

    Name of the provider in the backend.

..  confval:: button_label
    :name: provider-button-label
    :type: string
    :default: the title

    Text of the login button.

..  confval:: enabled
    :name: provider-enabled
    :type: boolean
    :default: true

    Disabled providers are not offered anywhere.

..  confval:: contexts
    :name: provider-contexts
    :type: list of strings
    :default: [frontend]

    Where the provider is offered: `frontend`, `backend` or both. Provider
    records have no such field: they are offered where they have a
    :ref:`user mapping <configuration-providers-provisioning>`.

..  confval:: account_actions
    :name: provider-account-actions
    :type: boolean
    :default: true for `bare_id` and `keycloak`

    Whether signed-in users can start account actions at the provider.

..  _configuration-providers-connection:

Connection
==========

..  confval:: issuer
    :name: provider-issuer
    :type: string
    :required: true

    The provider's issuer identifier. The metadata is discovered from
    :samp:`{issuer}/.well-known/openid-configuration` and validated.

..  confval:: client.id
    :name: provider-client-id
    :type: string
    :required: true

    The client ID registered at the provider.

..  confval:: client.authentication.method
    :name: provider-client-authentication-method
    :type: string
    :default: auto

    `auto` selects the strongest method the credentials, the security profiles
    and the provider support. Explicit values: `private_key_jwt`,
    `client_secret_jwt`, `client_secret_basic`, `client_secret_post`,
    `tls_client_auth`, `self_signed_tls_client_auth` (both need
    :confval:`extensions.mtls <provider-extensions-mtls>`), `none`.

    ..  tip::
        Provider metadata lists the methods a provider supports in general.
        If the client is registered for one specific method, configure it
        explicitly.

..  confval:: client.authentication.secret
    :name: provider-client-secret
    :type: secret reference

    The client secret: `env://VARIABLE`, `file:///path/to/file` or, in YAML,
    `plain:value` (not recommended). Secrets entered in records are encrypted
    when saved.

..  confval:: client.authentication.key
    :name: provider-client-key
    :type: key reference

    Private key for `private_key_jwt` (PEM or JWK): `file:///path/key.pem`,
    `env://VARIABLE` or inline. Keys pasted into records are encrypted when
    saved. The public keys to register are shown in the module.

..  confval:: client.authentication.key_passphrase
    :name: provider-client-key-passphrase
    :type: secret reference

    Passphrase of an encrypted PEM key.

..  confval:: scopes
    :name: provider-scopes
    :type: list of strings
    :default: []

    Scopes in addition to `openid`, e.g. `profile` and `email`. With
    `offline_access`, consent is requested as required by OpenID Connect.

..  _configuration-providers-security:

Security
========

..  confval:: profiles
    :name: provider-profiles
    :type: list of strings
    :default: []

    Security profiles in addition to the always active baseline: `oauth21`
    (OAuth 2.1 requirements), `fapi2-security` (FAPI 2.0 Security Profile:
    pushed authorization requests, issuer identification, `private_key_jwt` or
    mutual TLS, DPoP or mutual TLS, only PS256, ES256 and EdDSA), or `legacy`
    for providers that cannot meet the baseline (not recommended).

..  confval:: settings.pushed_authorization_requests
    :name: provider-settings-par
    :type: boolean
    :default: true

    Use pushed authorization requests if the provider supports them.

..  confval:: settings.token_signing_algorithms
    :name: provider-settings-token-signing-algorithms
    :type: list of strings

    Restrict the accepted ID token signature algorithms, e.g. `[PS256, ES256]`.

..  confval:: settings.max_clock_skew
    :name: provider-settings-max-clock-skew
    :type: integer (seconds)
    :default: 60

    Tolerated clock difference when validating tokens (at most 120 seconds
    with the baseline profile).

..  confval:: extensions.jar
    :name: provider-extensions-jar
    :type: object
    :default: not enabled

    Signed request objects (RFC 9101): the authorization request is signed with
    the client key (or the client secret) and, with pushed authorization
    requests, pushed to the provider. Options: `key` and `key_passphrase` for a
    separate signing key (needed with `tls_client_auth`), `algorithm`, and
    `by_reference: true`: without pushed authorization requests, the provider
    fetches the request object from TYPO3 at
    :samp:`…/{provider}/request-object?id=…` next to the callback (frontend and
    backend). Register this request URI prefix (shown in the module as
    `request_uris`) if the provider requires it. Backend module:
    :guilabel:`Signed request objects (JAR)`; the client key of the record is
    used.

    ..  code-block:: yaml

        extensions:
          jar: { by_reference: true }

..  confval:: extensions.dpop
    :name: provider-extensions-dpop
    :type: object
    :default: not enabled

    Binds the tokens to a key TYPO3 generates for every login (DPoP, RFC 9449);
    a stolen token can't be used without that key. `required: false` accepts bearer tokens from
    providers without DPoP support. Backend module: :guilabel:`Sender-constrained
    tokens with DPoP`.

    ..  code-block:: yaml

        extensions:
          dpop: { required: true }

..  confval:: extensions.mtls
    :name: provider-extensions-mtls
    :type: object
    :default: not enabled

    Mutual TLS (RFC 8705): TYPO3 presents a client certificate to the
    provider, which binds the tokens to it and can authenticate the client
    with it. `certificate` and `key` are file paths, `passphrase` is a secret
    reference. TYPO3's HTTP settings (proxy, CA bundle, allowed hosts) apply;
    the provider's mutual-TLS endpoints are used automatically. Backend
    module: tab :guilabel:`Mutual TLS`.

    ..  code-block:: yaml

        extensions:
          mtls:
            certificate: /var/www/keys/typo3-client.crt
            key: /var/www/keys/typo3-client.key
            passphrase: env://TYPO3_CLIENT_KEY_PASSPHRASE

..  confval:: backend.required_acr
    :name: provider-backend-required-acr
    :type: list of strings
    :default: []

    Backend logins must achieve one of these authentication context classes,
    e.g. `[phr]` for phishing-resistant methods (security keys, passkeys) or
    `[phrh]` for hardware-bound ones. In records: field
    :guilabel:`Required authentication strength` of the backend user mapping.

..  _configuration-providers-openid-connect:

OpenID Connect
==============

..  confval:: openid_connect.fetch_userinfo
    :name: provider-fetch-userinfo
    :type: boolean
    :default: true

    Fetch the UserInfo endpoint after login; its claims are available for
    the claim mapping.

..  confval:: openid_connect.default_max_age
    :name: provider-default-max-age
    :type: integer (seconds)

    Require an authentication not older than this at every login.

..  confval:: openid_connect.offline_access_requires_consent
    :name: provider-offline-access-requires-consent
    :type: boolean
    :default: true

    Add `prompt=consent` when `offline_access` is requested.

..  confval:: openid_connect.access_token_claims
    :name: provider-access-token-claims
    :type: boolean
    :default: true if a mapping refers to `access_token:…`, otherwise false

    Read the claims of the access token after login, see
    :ref:`configuration-providers-claims`. Only access tokens issued as JWT
    (RFC 9068) have claims for TYPO3; they are verified with the keys of the
    provider (signature, issuer, expiry, type).

..  _configuration-providers-provisioning:

Users
=====

See :ref:`users` for how these options work together.

Frontend and backend users are configured separately in
`provisioning.frontend` and `provisioning.backend`. `mode`,
`link_by_verified_email`, `claim_mapping` and `group_sync` can also be given
directly below `provisioning`; they then apply to both, unless a context sets
its own value.

In provider records, each context is a *user mapping* in the tab
:guilabel:`Users`: :guilabel:`Frontend users (website)` and
:guilabel:`Backend users (editors)`, each with at most one mapping
(:guilabel:`Allow frontend logins`, :guilabel:`Allow backend logins`). The
provider is only offered where it has a mapping. A mapping record holds the
options below for its context, the access conditions as lines `claim = value`
and, for the backend, the required authentication strength.

..  _configuration-providers-claims:

Claims
------

Access conditions, field mapping, group mapping and the username claim name a
claim. By default, the claims of the ID token and the UserInfo response are
combined; the UserInfo response takes precedence. A prefix takes the claim from
one source:

`id_token:groups`
    The claim of the ID token only.

`userinfo:groups`
    The claim of the UserInfo response only.

`access_token:roles`
    The claim of the access token, e.g. roles that Keycloak (`realm_access`,
    `resource_access`) or Microsoft Entra ID (`roles`) put only into the access
    token. Available if the provider issues access tokens as JWT; TYPO3 then
    reads them automatically (:confval:`openid_connect.access_token_claims
    <provider-access-token-claims>`).

Nested claims are addressed with dots: `access_token:realm_access.roles`. A claim
whose name contains dots itself, such as a URL, takes precedence.

..  code-block:: yaml

    provisioning:
      backend:
        access:
          - { claim: 'access_token:realm_access.roles', value: typo3-editor }
        group_mapping:
          - { claim: 'access_token:resource_access.typo3.roles', value: admin, group: 4 }
        claim_mapping:
          city: 'userinfo:locality'

In mapping records, the same references are used in the lines, e.g.
`access_token:realm_access.roles = typo3-editor`.

..  confval:: provisioning.<context>.access
    :name: provider-provisioning-access
    :type: list of conditions, or object
    :default: every user of the provider

    Only users whose claims meet these conditions may sign in to the frontend
    or the backend; others get the error `access_denied`, linked users as well.
    A condition is `{ claim: groups, value: editors }`: the claim has the value,
    or is a list containing it. `true`, `false` and numbers are compared as
    text; the value `*` requires the claim to be present and not empty. A list
    of conditions requires at least one of them; for all of them, use
    `{ match: all, rules: [...] }`.

    ..  code-block:: yaml

        provisioning:
          backend:
            access:
              match: all
              rules:
                - { claim: groups, value: editors }
                - { claim: email_verified, value: true }

..  confval:: provisioning.mode
    :name: provider-provisioning-mode
    :type: string
    :default: create_and_link

    `create_and_link`: use the linked user or create one; `create`: like
    `create_and_link`, but never link existing users by e-mail address;
    `link`: only users linked before can sign in. Per context:
    `provisioning.frontend.mode`, `provisioning.backend.mode`.

..  confval:: provisioning.link_by_verified_email
    :name: provider-provisioning-link-by-verified-email
    :type: boolean
    :default: false

    On first login, link an existing user with the same e-mail address if the
    provider marks it as verified and exactly one user has it.

    ..  warning::
        Enable this only for providers that really verify e-mail addresses and
        whose users you trust: whoever controls the address at the provider
        gets access to the TYPO3 user.

..  confval:: provisioning.frontend.storage_pid
    :name: provider-provisioning-frontend-storage-pid
    :type: integer
    :default: 0

    Folder for new frontend users. Without it, no frontend users are created.

..  confval:: provisioning.frontend.groups
    :name: provider-provisioning-frontend-groups
    :type: list of integers

    Groups of new frontend users.

..  confval:: provisioning.backend.groups
    :name: provider-provisioning-backend-groups
    :type: list of integers

    Groups of new backend users. Users created through OpenID Connect are
    never administrators.

..  confval:: provisioning.claim_mapping
    :name: provider-provisioning-claim-mapping
    :type: map of field to claim
    :default: email, first_name, last_name and name from the standard claims

    User fields set from claims at every login. Fields related to privileges
    (`admin`, `usergroup`, `password`, `disable`, mount points, permissions, …)
    can never be set from claims. Per context: `provisioning.<context>.claim_mapping`.
    In records: one `field = claim` per line.

..  confval:: provisioning.username_claim
    :name: provider-provisioning-username-claim
    :type: string
    :default: preferred_username

    Claim for the username of new users; falls back to `email` and a value
    derived from the subject. Usernames are made unique.

..  confval:: provisioning.group_mapping
    :name: provider-provisioning-group-mapping
    :type: list of rules

    Each rule grants a group when a claim contains a value. Per context:
    `provisioning.backend.group_mapping: [{ claim: groups, value: editors, group: 4 }]`;
    for both in one list: `{ claim: groups, value: editors, frontend_group: 3, backend_group: 4 }`.
    In records: one `claim = value => 4` per line in the mapping of the context.

..  confval:: provisioning.group_sync
    :name: provider-provisioning-group-sync
    :type: string
    :default: add

    `add`: mapped groups are only added; `sync`: mapped groups are also removed
    when their rule no longer matches. Groups assigned manually are never
    removed.
