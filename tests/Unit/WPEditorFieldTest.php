<?php

namespace BGoewert\WP_Settings\Tests\Unit;

use BGoewert\WP_Settings\WP_Editor_Field;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Settings_TestCase;

/**
 * Declaring an editor field: what the constructor accepts, and the handle a scoped copy gets.
 */
class WPEditorFieldTest extends WP_Settings_TestCase
{
    private const VALID = array(
        'post_type' => 'book',
        'meta'      => '_book_format',
        'type'      => 'select',
        'label'     => 'Format',
        'options'   => array('hardcover' => 'Hardcover'),
    );

    public static function invalid(): array
    {
        return array(
            'no post type'           => array(array('post_type' => '')),
            'no label'               => array(array('label' => '')),
            'meta and taxonomy'      => array(array('taxonomy' => 'genre')),
            'neither'                => array(array('meta' => null)),
            'unknown type'           => array(array('type' => 'color')),
            'single_term on meta'    => array(array('type' => 'single_term')),
            'unknown placement'      => array(array('placement' => 'sidebar')),
            'required not a rule'    => array(array('required' => true)),
            'select with no options' => array(array('options' => array())),
        );
    }

    #[DataProvider('invalid')]
    public function testADeclarationThatCannotDescribeOneControlThrows(array $override): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new WP_Editor_Field(array_filter(
            array_merge(self::VALID, $override),
            static function ($value) {
                return null !== $value;
            }
        ));
    }

    public function testASingleTermFieldOnATaxonomyIsAccepted(): void
    {
        $field = new WP_Editor_Field(array(
            'post_type' => 'book',
            'taxonomy'  => 'genre',
            'type'      => 'single_term',
            'label'     => 'Genre',
            'placement' => 'summary',
            'required'  => 'publish',
        ));

        $this->assertSame('genre', $field->key());
        $this->assertTrue($field->required);
        $this->assertSame('Genre', $field->panel);
        $this->assertSame('Genre is required to publish.', $field->message);
    }

    public function testDeclaredNamesAreTrimmedAndAPanelDefaultsToTheLabel(): void
    {
        $field = new WP_Editor_Field(array_merge(self::VALID, array(
            'post_type' => ' book ',
            'meta'      => ' _book_format ',
            'label'     => ' Format ',
            'panel'     => '  ',
        )));

        $this->assertSame('book', $field->post_type);
        $this->assertSame('_book_format', $field->key());
        $this->assertSame('meta', $field->storage());
        $this->assertSame('Format', $field->label);
        $this->assertSame('Format', $field->panel);
        $this->assertSame('panel', $field->placement);
        $this->assertFalse($field->required);
        $this->assertSame('', $field->help);
    }

    public function testDeclaredPanelHelpMessageAndOptionsAreKept(): void
    {
        $field = new WP_Editor_Field(array_merge(self::VALID, array(
            'panel'   => ' Book details ',
            'help'    => 'How it is bound.',
            'message' => 'Pick a format first.',
            'options' => array(1 => 'One', 'paperback' => 'Paperback'),
        )));

        $this->assertSame('Book details', $field->panel);
        $this->assertSame('How it is bound.', $field->help);
        $this->assertSame('Pick a format first.', $field->message);
        $this->assertSame(array(1 => 'One', 'paperback' => 'Paperback'), $field->options);
        $this->assertSame('Choose one Format, then publish again.', $field->multiple_message);
    }

    public function testEachTypeStoresOnlyWhatItCanHold(): void
    {
        $field = static function (string $type, array $extra = array()): WP_Editor_Field {
            return new WP_Editor_Field(array_merge(self::VALID, array('type' => $type), $extra));
        };

        $this->assertSame('hardcover', $field('select')->sanitize('hardcover'));
        $this->assertSame('', $field('select')->sanitize('ebook'));
        $this->assertSame(12, $field('number')->sanitize('12 seats'));
        $this->assertTrue($field('toggle')->sanitize('1'));
        $this->assertFalse($field('toggle')->sanitize(''));
        $this->assertSame('Plain', $field('text')->sanitize('<b>Plain</b>'));

        wp_settings_test_add_attachment(42, 'image/png');
        $this->assertSame(42, $field('media')->sanitize('42'));
        $this->assertSame(0, $field('media')->sanitize(43));
    }

    public function testADeclaredFieldRefusesRestWritesForItsPostType(): void
    {
        new WP_Editor_Field(array_merge(self::VALID, array('post_type' => 'magazine')));

        $this->assertNotEmpty($this->getRecordedFilters('rest_pre_insert_magazine'));
    }

    public function testTheHandleCarriesTheNamespaceSoAScopedCopyGetsItsOwn(): void
    {
        $this->assertSame('wp-settings-editor-fields-bgoewert-wp-settings', WP_Editor_Field::handle());
    }
}
