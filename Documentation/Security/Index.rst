..  _security:

========
Security
========

..  _security-protocol:

Protocol
========

*   Authorization code flow with PKCE (`S256`); pushed authorization requests
    when supported, so authorization parameters never pass the browser
*   Issuer identification (RFC 9207) when supported; mix-up protection by
    binding every transaction to one provider
*   Complete ID token validation (OpenID Connect Core 3.1.3.7, RFC 8725):
    signature with the provider's keys (automatic key rotation), allowed
    algorithms, `typ`, `iss`, `aud`, `azp`, `exp`, `iat`, `nbf`, `nonce`,
    `auth_time`, `acr`, `at_hash`
*   Security profiles (baseline, OAuth 2.1, FAPI 2.0) whose strictest
    requirements win; a provider that cannot meet them is refused with a clear
    error
*   Optional signed request objects (JAR) and sender-constrained tokens with
    DPoP or mutual TLS; the FAPI 2.0 profile requires them

..  _security-typo3:

TYPO3 integration
=================

*   The callback is validated completely before TYPO3's login runs; the
    authentication service only accepts the user resolved for this validated
    response, and only within the same request. It never reads submitted
    form data.
*   Every login starts a fresh session (no session fixation, no mix-up with a
    session of another user).
*   Pending logins are kept in an encrypted, integrity-protected cookie
    (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS), single-use, expiring, with
    a key derived from the TYPO3 encryption key for this purpose only.
*   A transaction started for one endpoint cannot complete another; a frontend
    login cannot satisfy the backend's authentication requirements.
*   Return URLs are restricted to the same host.
*   Privilege-related user fields can never be set from claims; users created
    through OpenID Connect are never administrators.
*   Client secrets and keys in records are encrypted (libsodium) with a key
    derived from the TYPO3 encryption key. Changing the encryption key makes
    them unreadable; enter them again afterwards.

..  _security-reporting:

Reporting vulnerabilities
=========================

Please report vulnerabilities privately via GitHub security advisories of the
`OIDC Authentication repository <https://github.com/sritterkh/php-oauth-oidc/security>`__.
