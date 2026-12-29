..  _start:

==================================
OIDC Authentication: OpenID Connect for TYPO3
==================================

:Extension key:
    oidcauthentication

:Package name:
    sritterkh/typo3-oidcauthentication

:Version:
    |release|

:Language:
    en

:Author:
    Steffen Ritter

:License:
    This document is published under the
    `Creative Commons BY 4.0 <https://creativecommons.org/licenses/by/4.0/>`__
    license; the extension is published under the MIT license.

:Rendered:
    |today|

----

Single sign-on with OpenID Connect for TYPO3 frontend and backend users. It
supports pushed authorization requests, security profiles and step-up
authentication, and its backend module rates the security of each provider.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Introduction <introduction>`

        What the extension does, which specifications it implements and how a
        login works.

    ..  card:: :ref:`Installation <installation>`

        Install the extension with Composer and set up the first provider.

    ..  card:: :ref:`Configuration <configuration>`

        Provider records, providers as code (YAML), extension and site
        settings.

    ..  card:: :ref:`Provider guides <provider-guides>`

        Step-by-step setup for Keycloak, Microsoft Entra ID, AD FS, Google,
        Auth0 and Bare.ID.

    ..  card:: :ref:`Frontend login <frontend>`

        Site set, endpoints, the login content element and view helpers.

    ..  card:: :ref:`Backend login <backend>`

        Login provider, required authentication strength and the password
        login policy.

    ..  card:: :ref:`Users <users>`

        How TYPO3 users are linked, created and kept up to date.

    ..  card:: :ref:`For developers <developer>`

        Step-up authentication and account actions in your own extensions.

..  toctree::
    :maxdepth: 2
    :titlesonly:
    :hidden:

    Introduction/Index
    Installation/Index
    Configuration/Index
    ProviderGuides/Index
    Frontend/Index
    Backend/Index
    Users/Index
    Developer/Index
    Security/Index
    CommandLine/Index
    Troubleshooting/Index
