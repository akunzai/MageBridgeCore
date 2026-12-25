<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model;

use MageBridge\Component\MageBridge\Site\Model\Config\Defaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Both configuration forms only offer settings that have a default, because
 * ConfigModel loads and stores no other names.
 */
#[CoversClass(Defaults::class)]
final class ConfigFormDefaultsTest extends TestCase
{
    /**
     * Composite fields whose inputs are named differently from the field.
     */
    private const COMPOSITE_FIELDS = [
        'disable_css', // renders disable_css_all and disable_css_mage
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function formProvider(): array
    {
        return [
            'administrator' => ['administrator/components/com_magebridge/forms/config.xml'],
            'site'          => ['components/com_magebridge/forms/config.xml'],
        ];
    }

    #[DataProvider('formProvider')]
    public function testEveryFormFieldHasADefault(string $path): void
    {
        $form = simplexml_load_file(JPATH_ROOT . '/' . $path);
        $this->assertNotFalse($form);

        $names = array_map(
            static fn (\SimpleXMLElement $field): string => (string) $field['name'],
            $form->xpath('//field[not(@type="spacer")]') ?: []
        );
        $this->assertNotEmpty($names);

        $known = array_merge(array_keys((new Defaults())->getDefaults()), self::COMPOSITE_FIELDS);

        $this->assertSame([], array_values(array_diff($names, $known)));
    }
}
