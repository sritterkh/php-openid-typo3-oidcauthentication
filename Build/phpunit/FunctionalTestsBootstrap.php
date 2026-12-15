<?php

declare(strict_types=1);

/*
 * Works in the monorepository (vendor/ at the root) and in the split repository (.Build/vendor/).
 */
foreach ([__DIR__ . '/../../.Build/vendor/autoload.php', __DIR__ . '/../../../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        break;
    }
}

(static function (): void {
    $testbase = new TYPO3\TestingFramework\Core\Testbase();
    $testbase->defineOriginalRootPath();
    $testbase->createDirectory(ORIGINAL_ROOT . 'typo3temp/var/tests');
    $testbase->createDirectory(ORIGINAL_ROOT . 'typo3temp/var/transient');
})();
