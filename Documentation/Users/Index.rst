..  _users:

=====
Users
=====

..  _users-access:

Who may sign in
===============

Every user of a provider may sign in unless the context (frontend or backend)
has :confval:`access conditions <provider-provisioning-access>`. In that case
the user's claims have to meet them, for example membership of the group
`editors` for the backend. The conditions are checked at every login, before a
user is looked up or created. A linked user who no longer meets them is
refused with `access_denied`. In provider records, the conditions belong to
the user mapping of the context.

..  _users-linking:

How users are found
===================

A user at a provider is identified by the provider's issuer and the subject
(`sub`). The e-mail address or username alone is never used, since both can
change or be reassigned. Links are stored in the table
`tx_oidcauthentication_identity`, separately for frontend and backend users.
At every login:

#.  If the identity is linked, that TYPO3 user is used. Disabled, expired or
    not yet active users cannot log in. If the linked user was deleted, the
    link is removed and the login continues as a first login.
#.  Otherwise, with :confval:`link_by_verified_email
    <provider-provisioning-link-by-verified-email>`, an existing user with the
    same verified e-mail address is linked, provided exactly one user has it
    (in the frontend: in the storage folder).
#.  Otherwise, depending on :confval:`provisioning.mode
    <provider-provisioning-mode>`, a new user is created or the login is
    refused with `user_not_linked`.

Several providers can be linked to one TYPO3 user, e.g. after linking by
e-mail address.

..  _users-identities:

Viewing and changing links
--------------------------

Administrators see the links of a user in the tab :guilabel:`Single sign-on`
of the frontend or backend user record (:guilabel:`Linked identities`), with
provider, issuer, subject, the time of linking and of the last login. All
links are listed in the table :guilabel:`Single sign-on identity` of the
:guilabel:`List` module on the root page.

*   To unlink, delete the identity. The next login with it counts as a first
    login again (a new user, linking by e-mail address or `user_not_linked`).
*   To link manually, add an identity to the user record, select the provider
    and enter the subject (`sub`) of the user at the provider. The issuer comes
    from the provider. An identity can only be linked to one user, otherwise
    the record is not saved.

..  warning::
    Whoever signs in with a linked identity uses the TYPO3 user. Only
    administrators can see and change links.

..  _users-creation:

New users
=========

New users get a random password that is never disclosed, the configured
groups, groups granted by the group mapping, and the mapped fields. The
username comes from :confval:`username_claim
<provider-provisioning-username-claim>` and is made unique (deleted users
included). Frontend users are created in the :confval:`storage folder
<provider-provisioning-frontend-storage-pid>`.

..  _users-updates:

Updates at every login
======================

Mapped fields are updated from the current claims. Mapped groups are added;
with :confval:`group_sync: sync <provider-provisioning-group-sync>`, mapped
groups are also removed when no longer granted. Groups assigned manually and
all fields related to privileges are never changed.
