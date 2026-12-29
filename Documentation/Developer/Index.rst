..  _developer:

==============
For developers
==============

..  _developer-step-up:

Step-up authentication
======================

Sensitive actions can require a stronger or more recent authentication than
the session has, for example a security key before bank details are changed.
The provider of the session authenticates the same user again, and the result
only counts for the session if issuer and subject match.

..  code-block:: php
    :caption: EXT:my_extension/Classes/Controller/BankDetailsController.php

    use Sritterkh\OpenIdConnect\Request\EapAcr;
    use Sritterkh\OidcAuthentication\StepUp\StepUp;
    use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;
    use TYPO3\CMS\Core\Http\RedirectResponse;

    final class BankDetailsController
    {
        public function __construct(private readonly StepUp $stepUp) {}

        public function editAction(ServerRequestInterface $request): ResponseInterface
        {
            $requirement = new StepUpRequirement(acr: [EapAcr::PHISHING_RESISTANT], maxAge: 600);
            if (!$this->stepUp->isSatisfied($request, $requirement)) {
                $url = $this->stepUp->url($request, $requirement, (string)$request->getUri());
                if ($url !== null) {
                    return new RedirectResponse($url, 303);
                }
                // The session was not created through OpenID Connect.
            }
            // …
        }
    }

The API works in the frontend and the backend:

`isSatisfied($request, $requirement)`
    Whether the session achieved one of the `acr` values and/or authenticated
    within `maxAge` seconds.

`url($request, $requirement, $returnUrl)`
    The URL starting the step-up, or `null` if the session was not created
    through OpenID Connect. Without `maxAge`, the user must sign in again in
    any case.

`state($request)`
    How the user authenticated: `provider`, `issuer`, `subject`, `acr`,
    `amr`, `authTime`.

`StepUpRequirement::recentAuthentication(300)`
    A fresh authentication within five minutes.

In Fluid:

..  code-block:: html

    <f:if condition="!{oidcauthentication:stepUp.satisfied(acr: 'phr', maxAge: 600)}">
        <a href="{oidcauthentication:stepUp.url(acr: 'phr', maxAge: 600)}">Confirm with your security key</a>
    </f:if>

If the user authenticates with another account at the provider, the step-up is
refused with `oidcauthentication_error=session_mismatch`.

..  _developer-account-actions:

Account actions
===============

For providers of type `bare_id` or `keycloak`, signed-in users can be sent to
the provider to manage their account (Keycloak application-initiated actions,
parameter `kc_action`):

..  code-block:: html

    <f:variable name="url" value="{oidcauthentication:account.actionUrl(name: 'UPDATE_PASSWORD')}" />
    <f:if condition="{url}"><a href="{url}">Change password</a></f:if>

In PHP: :php:`$stepUp->accountActionUrl($request, AccountAction::UPDATE_PASSWORD, $returnUrl)`.

Afterwards, the user returns to the return URL with `oidcauthentication_action` and
`oidcauthentication_action_status` (`success`, `cancelled` or `error`).

..  list-table::
    :header-rows: 1

    *   -   Action
        -   Purpose
    *   -   `UPDATE_PASSWORD`
        -   Change the password
    *   -   `webauthn-register-passwordless`
        -   Add a passkey
    *   -   `webauthn-register`
        -   Add a security key as second factor
    *   -   `CONFIGURE_TOTP`
        -   Set up an authenticator app
    *   -   `UPDATE_PROFILE`, `UPDATE_EMAIL`
        -   Edit the profile or e-mail address
    *   -   `delete_account`
        -   Delete the account at the provider
    *   -   `delete_credential:{id}`
        -   Remove a credential

Which actions are available depends on the required actions enabled at the
provider.

..  _developer-session:

Session data
============

The authentication state is stored in the TYPO3 session under the key
`oidcauthentication` (frontend: session data of the user, backend: session data) and is
read with :php:`StepUp::state()`. Tokens are not stored.
