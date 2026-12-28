# Changelog

All notable changes to `sritterkh/typo3-oidcauthentication` are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- The backend login screen showed TYPO3's own login button next to the provider buttons (TYPO3 14).
- The backend module failed for editors with German as backend language: the German labels were not well-formed XML.
  A unit test now checks every language file and that every label has a German translation.
- Redirects after failed frontend logins and after account actions (e.g. a Keycloak required action) no longer end on
  "page not found": `oidcauthentication_error`, `oidcauthentication_action` and `oidcauthentication_action_status`
  are excluded from the cHash calculation.

### Changed

- Provider records show the client secret, the client key and the client certificate only for the authentication
  methods that use them; values left in hidden fields have no effect. Tokens can be bound to the client certificate
  without certificate authentication ("Sender-constrained tokens": mutual TLS).
- Login templates: provider logos on the buttons, messages as notices, a stylesheet for the content element that
  follows the site's colors (custom properties `--oidcauthentication-*`), and BEM classes.
- Frontend and backend users are configured separately (`provisioning.frontend`, `provisioning.backend`): mode,
  linking by e-mail address, groups, field and group mapping, group synchronisation. Shared values below
  `provisioning` remain defaults for both. Provider records have one user mapping per context instead of the fields in
  the tab "Users" and the field "Use for"; they are offered where they have a mapping.
- Backend module: findings of the security assessment, ratings and all preset texts are translated (English, German);
  presets and provider types list the most common products first (Keycloak, Microsoft Entra ID) and all alike; the
  Bare.ID section is shown below the provider list.
- New extension icon and a module icon in the style of the TYPO3 module icons; Bare.ID logo instead of the monogram.

### Added

- Linked identities are visible to administrators: tab "Single sign-on" of frontend and backend users and the table
  "Single sign-on identity" in the List module. Identities can be unlinked (deleted) and linked manually (provider and
  subject); an identity can only be linked to one user.
- Access conditions per context (`provisioning.<context>.access`, field "Access conditions" of the user mapping): only
  users whose claims meet them (e.g. the group `editors`) may sign in to the frontend or the backend; others, linked
  users included, are refused with `access_denied`.
- Provider records and YAML providers: FAPI 2.0 Security Profile, signed request objects (JAR), DPoP-bound tokens
  (required or optional) and mutual TLS with a client certificate (tab "Mutual TLS"; `tls_client_auth` and
  `self_signed_tls_client_auth`), using TYPO3's HTTP client and settings.
- Request objects by reference (`extensions.jar.by_reference`, record option "by reference"): the provider fetches them
  from `…/{provider}/request-object?id=…` in the frontend and backend; the module shows the request URI to register.
- Provider type and preset Auth0; product icons for Microsoft Entra ID, AD FS, Google, Keycloak, Auth0 and OpenID
  Connect (generic) instead of monograms.
- Extension skeleton for TYPO3 13 LTS and 14.
- Provider configuration from records (table `tx_oidcauthentication_provider`, admin-only, root level) and from YAML
  (`config/system/oidcauthentication.yaml`), merged by `ProviderRepository`; invalid providers are reported without affecting
  others.
- Provisioning options with protected fields that can never be set from claims, claim and group mapping.
- Encryption of secrets stored in records (libsodium, key derived from the TYPO3 encryption key).
- OIDC Authentication environment from TYPO3 services: core HTTP client, PSR-17 factories, caching framework, logging.
- Frontend login: site set `oidcauthentication/frontend`, endpoints `_oidcauthentication/{provider}/login|callback|initiate`, login through
  TYPO3's authentication services, encrypted transaction cookie, open redirect protection for return URLs.
- Backend login: login provider on TYPO3's login screen, endpoints `{entry point}/oidcauthentication/{provider}/login|callback`
  continuing on TYPO3's own backend login (MFA, rate limiting), required authentication strength (`acr`), password
  login disabled globally or for members of marked backend groups (enforced in the authentication service).
- Configurable path segment of the frontend endpoints, globally and per site.
- Content element "Login with OpenID Connect" and view helpers for login buttons of several providers per site.
- Step-up API (`StepUp`, `StepUpRequirement`, view helpers) for stronger or fresher authentication in frontend and
  backend; the session keeps `acr`, `amr` and `auth_time`.
- Account actions for Bare.ID and Keycloak (application-initiated actions) in frontend and backend; provider types.
- Backend module "OpenID Connect": provider list with warnings, presets (Bare.ID, Keycloak, Entra ID, AD FS, Google,
  generic), redirect URIs, connection test, negotiated configuration, security grade and findings, public client keys.
- Encryption of secrets and inline private keys on save; command `oidcauthentication:assess` for pipelines.
- Manual for docs.typo3.org, TER release workflow, option to hide the Bare.ID section of the backend module.
- Logout: RP-initiated logout from the frontend, back-channel and front-channel logout ending frontend and backend
  sessions (session registry with hashed identifiers, session guard); logout URIs in the backend module.
- User provisioning per provider: link by issuer and subject, optional linking by verified e-mail, user creation,
  claim and group mapping with optional group synchronisation; identities in table `tx_oidcauthentication_identity`.
