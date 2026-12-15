..  _command-line:

============
Command line
============

..  code-block:: bash

    vendor/bin/typo3 oidcauthentication:assess [provider …] [--min-grade=B] [--details]

Tests the connection to the providers (all enabled ones by default) and
assesses their security configuration. The command fails if a provider is
invalid, unreachable or graded worse than `--min-grade` — use it in deployment
pipelines. `--details` lists all findings.
