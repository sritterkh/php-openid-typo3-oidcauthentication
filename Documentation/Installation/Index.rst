..  _installation:

============
Installation
============

..  _installation-composer:

Install with Composer
=====================

..  code-block:: bash

    composer require sritterkh/typo3-oidcauthentication

Then update the database schema, e.g. with
:bash:`vendor/bin/typo3 extension:setup`.

Requirements: PHP 8.4 or later with the extensions `sodium` and `openssl`,
TYPO3 13.4 LTS or 14.

..  _installation-first-provider:

Set up the first provider
=========================

#.  Open :guilabel:`System > OpenID Connect` and choose
    :guilabel:`Add provider`.
#.  Pick a preset, e.g. :guilabel:`Bare.ID` or :guilabel:`Keycloak`, and
    enter the issuer URL, the client ID and the client secret you received
    from the provider.
#.  Choose where the provider is offered: :guilabel:`Frontend`,
    :guilabel:`Backend` or both.
#.  Save, and open the provider in the module. Register the redirect URIs
    shown there at the provider, and check the connection test and the
    security grade.
#.  For the frontend, add the site set
    :guilabel:`OIDC Authentication: OpenID Connect frontend login` to your site and
    place the content element :guilabel:`Login with OpenID Connect` on a
    page. For the backend, the provider now appears on the login screen.

See :ref:`provider-guides` for the settings of each provider.
