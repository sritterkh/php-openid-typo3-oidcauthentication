CREATE TABLE tx_oidcauthentication_provider (
    identifier varchar(64) DEFAULT '' NOT NULL,
    title varchar(255) DEFAULT '' NOT NULL,
    provider_type varchar(32) DEFAULT 'generic' NOT NULL,
    account_actions varchar(1) DEFAULT '' NOT NULL,
    button_label varchar(255) DEFAULT '' NOT NULL,
    issuer varchar(1024) DEFAULT '' NOT NULL,
    discovery_mode varchar(16) DEFAULT 'openid' NOT NULL,
    client_id varchar(255) DEFAULT '' NOT NULL,
    authentication_method varchar(32) DEFAULT 'auto' NOT NULL,
    client_secret text,
    client_key varchar(1024) DEFAULT '' NOT NULL,
    client_key_passphrase text,
    scopes varchar(1024) DEFAULT 'profile email' NOT NULL,
    profiles varchar(255) DEFAULT '' NOT NULL,
    pushed_authorization_requests smallint(5) unsigned DEFAULT '1' NOT NULL,
    token_signing_algorithms varchar(255) DEFAULT '' NOT NULL,
    max_clock_skew int(11) unsigned DEFAULT '0' NOT NULL,
    request_objects smallint(5) unsigned DEFAULT '0' NOT NULL,
    dpop varchar(16) DEFAULT '' NOT NULL,
    tls_client_certificate varchar(1024) DEFAULT '' NOT NULL,
    tls_client_key varchar(1024) DEFAULT '' NOT NULL,
    tls_client_key_passphrase text,
    fetch_userinfo smallint(5) unsigned DEFAULT '1' NOT NULL,
    offline_access_requires_consent smallint(5) unsigned DEFAULT '1' NOT NULL,
    default_max_age int(11) unsigned DEFAULT '0' NOT NULL,
    frontend_mapping int(11) unsigned DEFAULT '0' NOT NULL,
    backend_mapping int(11) unsigned DEFAULT '0' NOT NULL,

    UNIQUE KEY identifier (identifier)
);

-- User mappings of a provider, one per context (frontend, backend).
CREATE TABLE tx_oidcauthentication_mapping (
    parent int(11) unsigned DEFAULT '0' NOT NULL,
    context varchar(16) DEFAULT 'frontend' NOT NULL,
    access_rules text,
    access_match varchar(8) DEFAULT 'any' NOT NULL,
    required_acr varchar(255) DEFAULT '' NOT NULL,
    provisioning_mode varchar(32) DEFAULT 'create_and_link' NOT NULL,
    link_by_verified_email smallint(5) unsigned DEFAULT '0' NOT NULL,
    storage_pid int(11) unsigned DEFAULT '0' NOT NULL,
    fe_groups varchar(1024) DEFAULT '' NOT NULL,
    be_groups varchar(1024) DEFAULT '' NOT NULL,
    group_mapping text,
    group_sync smallint(5) unsigned DEFAULT '0' NOT NULL,
    claim_mapping text,

    KEY parent (parent, deleted)
);

-- Links of provider identities to users (TCA: admin-only, inline in the user records).
CREATE TABLE tx_oidcauthentication_identity (
    uid int(11) unsigned NOT NULL auto_increment,
    pid int(11) unsigned DEFAULT '0' NOT NULL,
    crdate int(11) unsigned DEFAULT '0' NOT NULL,
    tstamp int(11) unsigned DEFAULT '0' NOT NULL,
    context varchar(16) DEFAULT '' NOT NULL,
    provider varchar(64) DEFAULT '' NOT NULL,
    issuer varchar(1024) DEFAULT '' NOT NULL,
    subject varchar(255) DEFAULT '' NOT NULL,
    issuer_hash char(64) DEFAULT '' NOT NULL,
    user_uid int(11) unsigned DEFAULT '0' NOT NULL,
    last_login int(11) unsigned DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    UNIQUE KEY identity (context, issuer_hash),
    KEY user (context, user_uid)
);

CREATE TABLE fe_users (
    tx_oidcauthentication_identities int(11) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE be_users (
    tx_oidcauthentication_identities int(11) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE be_groups (
    tx_oidcauthentication_require_oidc tinyint(1) unsigned DEFAULT '0' NOT NULL
);

-- Sessions created through OpenID Connect, to end them on back- and front-channel logout. Only a hash of the TYPO3
-- session identifier is stored.
CREATE TABLE tx_oidcauthentication_session (
    uid int(11) unsigned NOT NULL auto_increment,
    pid int(11) unsigned DEFAULT '0' NOT NULL,
    crdate int(11) unsigned DEFAULT '0' NOT NULL,
    context varchar(16) DEFAULT '' NOT NULL,
    session_hash char(64) DEFAULT '' NOT NULL,
    provider varchar(64) DEFAULT '' NOT NULL,
    issuer_hash char(64) DEFAULT '' NOT NULL,
    subject_hash char(64) DEFAULT '' NOT NULL,
    sid_hash char(64) DEFAULT '' NOT NULL,
    user_uid int(11) unsigned DEFAULT '0' NOT NULL,
    revoked int(11) unsigned DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    UNIQUE KEY session (context, session_hash),
    KEY subject (issuer_hash, subject_hash),
    KEY sid (issuer_hash, sid_hash)
);
