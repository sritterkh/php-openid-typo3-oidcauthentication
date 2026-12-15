..  _configuration:

=============
Configuration
=============

Providers come from two sources, which can be combined:

Provider records
    Maintained in :guilabel:`System > OpenID Connect` by administrators,
    stored in the table `tx_oidcauthentication_provider` on the root level.

Providers as code
    Defined in a YAML file (default: :file:`config/system/oidcauthentication.yaml`),
    versioned with the project and shown read-only in the module. If a YAML
    provider has the identifier of a record, the YAML provider wins.

Both use the same options. An invalid provider is reported in the module and
by :ref:`oidcauthentication:assess <command-line>`, and never affects other providers.

..  toctree::
    :titlesonly:

    Providers
    ExtensionSettings
    SiteSettings
