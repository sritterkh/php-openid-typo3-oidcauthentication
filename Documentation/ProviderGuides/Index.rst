..  _provider-guides:

===============
Provider guides
===============

The steps are the same for every provider. Register TYPO3 as a client at the
provider, add the provider in :guilabel:`System > OpenID Connect` with the
matching preset, and register the redirect URIs shown in the module. The
protocol options are negotiated automatically, and the module shows what was
chosen along with a security grade.

..  contents::
    :local:
    :depth: 1

..  _provider-guides-keycloak:

Keycloak
========

#.  In the realm, create a client of type OpenID Connect. Enable
    :guilabel:`Client authentication` and the :guilabel:`Standard flow`.
#.  Add the redirect URIs shown in the TYPO3 module to
    :guilabel:`Valid redirect URIs`.
#.  Copy the secret from the :guilabel:`Credentials` tab. Alternatively,
    choose :guilabel:`Signed JWT` there and register the public keys shown in
    the TYPO3 module for `private_key_jwt`.
#.  In TYPO3, choose the preset :guilabel:`Keycloak` and enter the issuer
    :samp:`https://{host}/realms/{realm}`, the client ID and the secret.

For :confval:`backend.required_acr <provider-backend-required-acr>`, map the
`acr` values to levels of authentication in the realm settings
(:guilabel:`ACR to LoA mapping`) and use an authentication flow with
conditions on the level. :ref:`Account actions <developer-account-actions>`
are available for the required actions enabled in the realm.

Keycloak puts realm and client roles only into the access token. Refer to them
as `access_token:realm_access.roles` or
`access_token:resource_access.{client}.roles` in access conditions and group
mappings (:ref:`configuration-providers-claims`), or add a mapper that copies
them into the ID token.

..  _provider-guides-entra-id:

Microsoft Entra ID
==================

#.  In the Microsoft Entra admin center, open
    :guilabel:`App registrations > New registration`. Add the redirect URIs
    shown in the TYPO3 module as platform :guilabel:`Web`.
#.  Create a client secret under :guilabel:`Certificates & secrets`, or
    upload a certificate for `private_key_jwt`.
#.  Add the optional claims `email`, `given_name` and `family_name` under
    :guilabel:`Token configuration` if you map them.
#.  In TYPO3, choose the preset :guilabel:`Microsoft Entra ID` and enter the
    issuer :samp:`https://login.microsoftonline.com/{tenant-id}/v2.0` with your
    tenant ID, the application (client) ID and the secret.

Use the tenant-specific issuer: the multi-tenant endpoints (`common`,
`organizations`) do not have one fixed issuer, which OpenID Connect requires.

..  _provider-guides-adfs:

Active Directory Federation Services (AD FS)
============================================

#.  In the AD FS management console, add an application group with a
    :guilabel:`Server application`. Enter the redirect URIs shown in the
    TYPO3 module and generate a shared secret.
#.  Configure the claims to issue with issuance transform rules; request the
    scope `allatclaims` to receive them in the ID token.
#.  In TYPO3, choose the preset :guilabel:`Active Directory Federation
    Services` and enter the issuer :samp:`https://{adfs-host}/adfs`, the client
    identifier and the secret.

..  _provider-guides-google:

Google
======

#.  In the Google Cloud console, create an OAuth client ID of type
    :guilabel:`Web application` and add the redirect URIs shown in the TYPO3
    module as authorized redirect URIs.
#.  In TYPO3, choose the preset :guilabel:`Google`; the issuer
    `https://accounts.google.com` is filled in. Enter the client ID and the
    client secret.

Google accounts are not limited to your organisation. For Google Workspace,
restrict access with the provisioning mode `link`, or check the `hd` claim
(hosted domain) in a group mapping rule. Observe Google's branding guidelines
for login buttons.

..  _provider-guides-auth0:

Auth0
=====

#.  In the Auth0 dashboard, create an application of type
    :guilabel:`Regular Web Application` and add the redirect URIs shown in the
    TYPO3 module as allowed callback URLs (and the post-logout redirect URI as
    allowed logout URL).
#.  In TYPO3, choose the preset :guilabel:`Auth0` and enter the issuer
    :samp:`https://{tenant}.{region}.auth0.com/` (with the trailing slash, or
    your custom domain), the client ID and the client secret. For
    `private_key_jwt`, register the public key shown in the module under
    :guilabel:`Credentials`.

..  _provider-guides-other:

Other OpenID Providers
======================

Any provider supporting OpenID Connect Discovery works with the preset
:guilabel:`OpenID Connect`. The connection test in the module shows whether
the provider's metadata is valid and which options were negotiated.

..  _provider-guides-bare-id:

Bare.ID
=======

`Bare.ID <https://www.bare.id>`__ is a managed identity platform built on
Keycloak and operated in Germany.

#.  In the Bare.ID administration, create an OpenID Connect client with
    client authentication (confidential client) and the standard flow
    (authorization code).
#.  Enter the redirect URIs shown in the TYPO3 module as valid redirect URIs.
#.  In TYPO3, choose the preset :guilabel:`Bare.ID` and enter the issuer URL
    shown in the Bare.ID administration, the client ID and the client secret.

Bare.ID supports pushed authorization requests, passkeys and security keys
(`acr` values for :confval:`backend.required_acr
<provider-backend-required-acr>` and :ref:`step-up <developer-step-up>`), and
:ref:`account actions <developer-account-actions>` such as changing the
password or adding a passkey from the website.
