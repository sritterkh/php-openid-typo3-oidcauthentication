..  _introduction:

============
Introduction
============

OIDC Authentication connects TYPO3 to OpenID Providers such as Keycloak,
Microsoft Entra ID, AD FS, Google, Auth0 or Bare.ID. Website users and editors sign in at the
provider; TYPO3 receives a validated identity and logs in the matching TYPO3
user — or creates one.

..  _introduction-features:

Features
========

*   Frontend login for website users and backend login for editors, several
    providers per site
*   Providers as records with a backend module, or as code in a YAML file
*   Secure defaults: authorization code flow with PKCE, pushed authorization
    requests (PAR, RFC 9126), issuer identification (RFC 9207), complete ID
    token validation, optional OAuth 2.1 profile
*   Automatic negotiation of the strongest options a provider supports, and a
    security grade with findings for every provider
*   User provisioning: link by issuer and subject, optional linking by
    verified e-mail address, user creation, claim and group mapping
*   Backend: required authentication strength (e.g. phishing-resistant
    methods), password login disabled globally or for selected groups
*   Step-up authentication API for sensitive actions
*   Account actions for Bare.ID and Keycloak: change password, add a passkey,
    set up an authenticator app — started from the website
*   Encrypted storage of client secrets and keys
*   TYPO3 13 LTS and TYPO3 14

..  _introduction-how-it-works:

How a login works
=================

#.  The user clicks a login button. TYPO3 sends the authorization request
    to the provider — by default as pushed authorization request, so the
    browser only sees a reference.
#.  The user authenticates at the provider and is redirected back to TYPO3's
    callback endpoint.
#.  OIDC Authentication validates the response completely: state, PKCE, issuer, the
    ID token's signature and claims, nonce, and the required authentication
    strength.
#.  Only then does TYPO3's own login run: an authentication service logs in
    exactly the TYPO3 user resolved for this identity, in a fresh session.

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
