..  _users:

=====
Users
=====

..  _users-access:

Who may sign in
===============

Every user of a provider may sign in, unless the context (frontend or
backend) has :confval:`access conditions <provider-provisioning-access>`:
then the claims of the user must meet them, e.g. membership of the group
`editors` for the backend. The conditions are checked at every login, before
a user is looked up or created; a user who no longer meets them is refused
with `access_denied` although linked. In provider records, the conditions are
part of the user mapping of the context.

..  _users-linking:

How users are found
===================

A user at a provider is identified by the provider's issuer and the subject
(`sub`) — never by the e-mail address or username alone, which can change or be
reassigned. Links are stored in the table `tx_oidcauthentication_identity`, separately
for frontend and backend users. At every login:

#.  If the identity is linked, that TYPO3 user is used. Disabled, expired or
    not yet active users cannot log in. If the linked user was deleted, the
    link is removed and the login continues as a first login.
#.  Otherwise, with :confval:`link_by_verified_email
    <provider-provisioning-link-by-verified-email>`, an existing user with the
    same verified e-mail address is linked — only if exactly one user has it
    (in the frontend: in the storage folder).
#.  Otherwise, depending on :confval:`provisioning.mode
    <provider-provisioning-mode>`, a new user is created or the login is
    refused with `user_not_linked`.

Several providers can be linked to one TYPO3 user, e.g. after linking by
e-mail address.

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
