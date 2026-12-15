..  _backend:

=============
Backend login
=============

Providers with the context `backend` appear on TYPO3's login screen as
:guilabel:`Single sign-on`. Register
:samp:`https://{host}/typo3/oidcauthentication/{provider}/callback` at the provider
(shown in the module).

After the provider's response is validated, TYPO3's own backend login takes
over: rate limiting, multi-factor authentication configured in TYPO3 and
session handling apply as usual. Users created through OpenID Connect are
never administrators.

Back-channel and front-channel logout end backend sessions too; for providers
offered only in the backend, register
:samp:`https://{host}/typo3/oidcauthentication/{provider}/backchannel-logout` (or
`frontchannel-logout`).

..  _backend-required-acr:

Required authentication strength
================================

With :confval:`backend.required_acr <provider-backend-required-acr>`, backend
logins must achieve a stronger method, e.g. `phr` for phishing-resistant
authentication with security keys or passkeys. Logins without it are refused
with a message asking the user to sign in again with such a method.

..  _backend-password-login:

Password login
==============

The extension setting :confval:`backendPasswordLogin
<oidcauthentication-backendpasswordlogin>` restricts password logins. The decision is
enforced in the authentication service, not only by hiding the form.

*   `groups`: mark backend groups with :guilabel:`Require OpenID Connect
    login`; their members (also through subgroups) can no longer use
    passwords.
*   `disabled`: password logins are refused for everyone.

..  warning::

    Make sure a working backend provider exists before restricting password
    logins. The module warns when no backend provider is available. To regain
    access in an emergency, set the option back in
    :file:`config/system/additional.php`:

    ..  code-block:: php

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['oidcauthentication']['backendPasswordLogin'] = 'allowed';

..  _backend-module:

Backend module
==============

:guilabel:`System > OpenID Connect` (administrators) lists all providers and
offers presets for new ones. For each provider it shows:

*   the redirect URIs to register, per site and for the backend
*   a connection test: discovery and validation of the provider metadata
*   the negotiated configuration: client authentication, pushed authorization
    requests, PKCE, issuer identification, signature algorithms
*   a security grade (A–F) with findings and recommendations
*   the public client keys for `private_key_jwt`
