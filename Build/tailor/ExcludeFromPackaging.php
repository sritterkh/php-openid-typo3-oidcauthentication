<?php

declare(strict_types=1);

/*
 * Files and directories not included in the TER package (TYPO3_EXCLUDE_FROM_PACKAGING).
 */
return [
    'directories' => ['.Build', '.git', '.github', 'Build', 'Tests', 'vendor', 'Documentation-GENERATED-temp'],
    'files' => ['.gitattributes', '.gitignore', '.editorconfig', 'phpunit.xml.dist', 'composer.lock'],
];
