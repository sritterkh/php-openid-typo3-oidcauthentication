# Changelog

All notable changes to `sritterkh/typo3-oidcauthentication` are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0] - 2026-12-30

Released because `sritterkh/oauth-client` 1.3.0 and `sritterkh/integration-kit` 1.3.0 are required; no changes of
its own.

## [1.2.0] - 2026-12-29

Released because `sritterkh/integration-kit` 1.2.0 is required; no changes of its own.

### Changed

- Other php-openid packages are required with version ranges (e.g. `^1.1`) instead of the same version: a release
  tag only releases the packages it changes and their dependents.

## [1.1.0] - 2026-12-29

### Added

- Claims from one source in access conditions, mappings and the username claim: `id_token:…`, `userinfo:…` and
  `access_token:…` (access tokens issued as JWT, read automatically when referenced), nested claims with dots, e.g.
  `access_token:realm_access.roles`.

## [1.0.0] - 2026-12-28

First stable release.

### Added

- OpenID Connect login for frontend and backend users of TYPO3 13 LTS and 14.
- Providers as records with a backend module and as code (`config/system/oidcauthentication.yaml`); secrets and keys in
  records are encrypted; presets for Keycloak, Microsoft Entra ID, Google, AD FS, Auth0, any OpenID Provider and
  Bare.ID.
- Backend module "OpenID Connect": redirect URIs to register, connection test, negotiated configuration, security
  grade with findings and recommendations, public client keys; command `oidcauthentication:assess` for pipelines.
- Security: pushed authorization requests, security profiles (OAuth 2.1, FAPI 2.0), signed request objects (also by
  reference), DPoP and mutual TLS; credential fields shown per authentication method.
- Frontend login: site set `oidcauthentication/frontend`, endpoints below a configurable path segment, content element
  "Login with OpenID Connect" with an optional stylesheet, view helpers, open redirect protection.
- Backend login: login provider next to the password login, required authentication strength (`acr`), password login
  disabled globally or per backend group.
- Users per context (frontend, backend): access conditions on claims, creating and/or linking users (issuer + subject,
  optionally verified e-mail address), field and group mapping with synchronisation.
- Linked identities visible to administrators (tab "Single sign-on", List module), manual linking and unlinking.
- Logout: RP-initiated, back-channel and front-channel logout for frontend and backend sessions.
- Step-up API and account actions (Keycloak application-initiated actions) for frontend and backend.
- English and German labels; manual for docs.typo3.org.

[1.0.0]: https://github.com/sritterkh/php-openid/releases/tag/v1.0.0
