..  _introduction:

============
Introduction
============

OIDC Authentication connects TYPO3 to OpenID Providers such as Keycloak,
Microsoft Entra ID, AD FS, Google, Auth0 or Bare.ID. Website users and editors
sign in at the provider. TYPO3 gets a validated identity back and logs in the
matching TYPO3 user, or creates one.

..  _introduction-features:

Features
========

*   Frontend login for website users and backend login for editors, several
    providers per site
*   Providers as records with a backend module, or as code in a YAML file
*   Authorization code flow with PKCE, pushed authorization requests (PAR,
    RFC 9126), issuer identification (RFC 9207) and full ID token validation
    by default; OAuth 2.1 profile on request
*   Automatic negotiation of the strongest options a provider supports, and a
    security grade with findings for every provider
*   User provisioning: link by issuer and subject, optional linking by
    verified e-mail address, user creation, claim and group mapping
*   Backend: required authentication strength (e.g. phishing-resistant
    methods), password login disabled globally or for selected groups
*   Step-up authentication API for sensitive actions
*   Account actions for Bare.ID and Keycloak, started from the website:
    change password, add a passkey, set up an authenticator app
*   Encrypted storage of client secrets and keys
*   TYPO3 13 LTS and TYPO3 14

..  _introduction-how-it-works:

How a login works
=================

#.  The user clicks a login button. TYPO3 sends the authorization request
    to the provider, by default as a pushed authorization request, so the
    browser only sees a reference.
#.  The user authenticates at the provider and is redirected back to TYPO3's
    callback endpoint.
#.  OIDC Authentication validates the whole response: state, PKCE, issuer, the
    ID token's signature and claims, nonce, and the required authentication
    strength.
#.  After that, TYPO3's own login takes over. An authentication service logs
    in the TYPO3 user resolved for this identity, in a new session.

OIDC Authentication builds on the framework-independent libraries
`sritterkh/openid-connect <https://github.com/sritterkh/php-openid-openid-connect>`__ and
`sritterkh/oauth-client <https://github.com/sritterkh/php-openid-oauth-client>`__.

..  _introduction-bare-id:

Bare.ID
=======

`Bare.ID <https://www.bare.id>`__ is a managed identity platform built on
Keycloak and operated in Germany. All features of this extension, including
account actions and step-up authentication, work with Bare.ID. The backend
module offers a preset and shows a section about Bare.ID, which can be hidden
with the extension setting :confval:`showBareIdPromotion
<oidcauthentication-showbareidpromotion>`.
