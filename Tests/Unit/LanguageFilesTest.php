<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit;

use LibXMLError;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Every language file is well-formed XLIFF, and every English label has a German translation. A malformed file
 * breaks every backend page that uses it for users of that language.
 */
#[CoversNothing]
final class LanguageFilesTest extends TestCase
{
    private const DIRECTORY = __DIR__ . '/../../Resources/Private/Language';

    /**
     * @return iterable<string, array{string}>
     */
    public static function englishFiles(): iterable
    {
        $files = glob(self::DIRECTORY . '/locallang*.xlf');
        foreach ($files === false ? [] : $files as $file) {
            yield basename($file) => [basename($file)];
        }
    }

    #[Test]
    #[DataProvider('englishFiles')]
    public function everyLabelIsTranslatedToGerman(string $file): void
    {
        $english = self::units($file, 'source');
        $german = self::units('de.' . $file, 'target');

        self::assertNotSame([], $english);
        self::assertSame([], array_diff(array_keys($english), array_keys($german)), 'labels without German translation');
        self::assertSame([], array_diff(array_keys($german), array_keys($english)), 'German labels without English source');
        foreach ($german as $id => $target) {
            self::assertNotSame('', trim($target), \sprintf('the German translation of "%s" is empty', $id));
        }
    }

    /**
     * @return array<string, string> id => text
     */
    private static function units(string $file, string $element): array
    {
        $content = file_get_contents(self::DIRECTORY . '/' . $file);
        self::assertIsString($content, $file . ' cannot be read');

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content);
        $errors = \array_map(static fn(LibXMLError $error): string => trim($error->message) . ' (line ' . $error->line . ')', libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        self::assertInstanceOf(SimpleXMLElement::class, $xml, $file . ' is not well-formed: ' . implode('; ', $errors));

        $units = [];
        $transUnits = $xml->xpath('//*[local-name()="trans-unit"]');
        foreach (\is_array($transUnits) ? $transUnits : [] as $unit) {
            $text = $unit->xpath('*[local-name()="' . $element . '"]');
            $units[(string) $unit['id']] = \is_array($text) && isset($text[0]) ? (string) $text[0] : '';
        }

        return $units;
    }
}
