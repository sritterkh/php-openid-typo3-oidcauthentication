..  _troubleshooting:

===============
Troubleshooting
===============

The provider reports an invalid redirect URI
    Register exactly the URIs shown in :guilabel:`System > OpenID Connect`.
    They depend on the site base, the :confval:`path segment
    <oidcauthentication-frontendpathsegment>` and the backend entry point.

`transaction.not_found` after returning from the provider
    The transaction cookie was not sent back: the login was started in another
    browser, on another host than the redirect URI, or cookies are blocked.
    Make sure the site is reached through the host of the redirect URI.

`user_not_linked`
    The provider only links existing users (`mode: link`), and the identity is
    not linked yet. Use `create_and_link` or enable linking by verified e-mail
    address.

The connection test fails
    The module shows the error. Common causes: a wrong issuer (it must match
    the `issuer` in the provider's metadata exactly), the server cannot reach
    the provider (proxy settings in `$GLOBALS['TYPO3_CONF_VARS']['HTTP']`), or
    the provider does not meet the security profiles.

Client authentication fails although the secret is correct
    The client may be registered for one specific method. Set
    :confval:`client.authentication.method
    <provider-client-authentication-method>` explicitly.

Locked out of the backend
    See :ref:`backend-password-login`.

Logs
    OIDC Authentication logs through TYPO3's logging framework with loggers named after
    its classes; configure them with
    `$GLOBALS['TYPO3_CONF_VARS']['LOG']['OIDC Authentication']['Typo3']`. Failed logins
    are logged with their reason, never with tokens or secrets.
