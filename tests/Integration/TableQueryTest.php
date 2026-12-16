<?php

declare(strict_types=1);

namespace BGoewert\WP_Settings\Tests\Integration;

use BGoewert\WP_Settings\WP_Settings_Table;
use BGoewert\WP_Settings\WP_Settings_Table_Custom_Table_Storage;
use BGoewert\WP_Settings\WP_Settings_Table_Option_Storage;
use BGoewert\WP_Settings\WP_Settings_Table_Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Seiler\Test\IntegrationTestCase;

/**
 * A table query answered in SQL by the database adapter, against MariaDB.
 *
 * The SQL path and the PHP filter have to list the same rows, so each query
 * runs through a table on each adapter and the two listings are compared.
 */
#[Group('integration')]
final class TableQueryTest extends IntegrationTestCase
{
    use RenderedHtml;

    protected bool $runInIntegration = true;

    private const TABLE  = 'wps_it_mail_log';
    private const OPTION = 'wps_it_mail_log_option';

    private WP_Settings_Table_Custom_Table_Storage $database;
    private WP_Settings_Table_Option_Storage $option;

    protected function setUp(): void
    {
        parent::setUp();

        wp_set_current_user(1);
        $_GET = array();

        $this->database = new WP_Settings_Table_Custom_Table_Storage(self::TABLE, 'enabled', array(
            'columns' => array('recipient', 'subject', 'template'),
        ));
        $this->option = new WP_Settings_Table_Option_Storage(self::OPTION);

        $rows = array();
        for ($i = 1; $i <= 12; $i++) {
            // Saved in the same second, so the database orders them by id: pad it.
            $id        = sprintf('mail-%02d', $i);
            $rows[$id] = array(
                'id'        => $id,
                'recipient' => "member{$i}@example.com",
                'subject'   => $i === 7 ? '100% off' : "Subject {$i}",
                'template'  => array('welcome', 'newsletter', 'reset')[($i - 1) % 3],
                'body'      => "Body text {$i}",
                'enabled'   => $i % 2 === 1,
            );
        }

        $this->database->replace_rows($rows);
        $this->option->replace_rows($rows);
    }

    protected function tearDown(): void
    {
        global $wpdb;

        $wpdb->query('DROP TABLE IF EXISTS `' . $wpdb->prefix . self::TABLE . '`'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a constant identifier.
        delete_option(self::TABLE . '_schema_version');
        delete_option(self::OPTION);
        $_GET = array();

        parent::tearDown();
    }

    private function table(WP_Settings_Table_Storage $storage, array $search = array('recipient', 'subject')): WP_Settings_Table
    {
        $table = new WP_Settings_Table(array(
            'id'        => 'mail_log',
            'tab'       => 'mail',
            'title'     => 'Email log',
            'read_only' => true,
            'storage'   => $storage,
            'search'    => $search,
            'filters'   => array(
                'template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome', 'newsletter' => 'Newsletter', 'reset' => 'Reset')),
                'enabled'  => array('label' => 'Status', 'options' => array('enabled' => 'Enabled', 'disabled' => 'Disabled')),
            ),
            'per_page'  => 3,
            'order'     => 'desc',
            'columns'   => array(array('key' => 'recipient', 'label' => 'Recipient')),
        ));
        $table->set_text_domain('wp_settings_harness');

        return $table;
    }

    /**
     * Row ids and the count line a table lists for the current $_GET.
     *
     * @return array{0: list<string>, 1: string}
     */
    private function listing(WP_Settings_Table $table): array
    {
        ob_start();
        $table->render('wp_settings_harness', 'mail');
        $html = (string) ob_get_clean();

        $ids = array_map(
            static fn (\DOMElement $tr): string => $tr->getAttribute('data-row-id'),
            self::elements($html, '//tbody/tr[@data-row-id]')
        );

        return array($ids, trim(self::element($html, '//*[@role="status"]')->textContent));
    }

    /** @return array<string, array{0: array, 1: list<string>, 2: string}> */
    public static function queries(): array
    {
        return array(
            'no query, newest first'    => array(array(), array('mail-12', 'mail-11', 'mail-10'), '12 items'),
            'second page'               => array(array('wps_paged' => '2'), array('mail-09', 'mail-08', 'mail-07'), '12 items'),
            'search, any case'          => array(array('wps_search' => 'MEMBER1'), array('mail-12', 'mail-11', 'mail-10'), '4 items'),
            'search, second key'        => array(array('wps_search' => 'subject 1'), array('mail-12', 'mail-11', 'mail-10'), '4 items'),
            'search, a literal percent' => array(array('wps_search' => '0%'), array('mail-07'), '1 item'),
            'search, a literal underscore' => array(array('wps_search' => 'member_'), array(), '0 items'),
            'template filter'           => array(array('wps_filter' => array('template' => 'reset')), array('mail-12', 'mail-09', 'mail-06'), '4 items'),
            'status filter'             => array(array('wps_filter' => array('enabled' => 'disabled')), array('mail-12', 'mail-10', 'mail-08'), '6 items'),
            'search and filters'        => array(array('wps_search' => 'member1', 'wps_filter' => array('template' => 'welcome', 'enabled' => 'enabled')), array('mail-01'), '1 item'),
            'page past the end'         => array(array('wps_search' => 'member1', 'wps_paged' => '9'), array('mail-01'), '4 items'),
        );
    }

    /**
     * @param array        $get   Request query.
     * @param list<string> $ids   Rows expected on the page.
     * @param string       $count Count line expected.
     */
    #[DataProvider('queries')]
    public function test_sql_and_php_list_the_same_rows(array $get, array $ids, string $count): void
    {
        $_GET = $get;

        self::assertSame(array($ids, $count), $this->listing($this->table($this->database)), 'SQL');
        self::assertSame(array($ids, $count), $this->listing($this->table($this->option)), 'PHP');
    }

    public function test_mapped_keys_are_answered_in_sql(): void
    {
        $result = $this->database->query_rows(array(
            'search'      => 'member1',
            'search_keys' => array('recipient'),
            'filters'     => array('template' => 'welcome', 'enabled' => 'enabled'),
            'page'        => 1,
            'per_page'    => 50,
            'order'       => 'asc',
        ));

        self::assertNotNull($result);
        self::assertSame(array('mail-01'), array_keys($result['rows']));
        self::assertSame(1, $result['total']);
        // The unmapped remainder still comes back from the JSON column.
        self::assertSame('Body text 1', $result['rows']['mail-01']['body']);
    }

    public function test_an_unmapped_key_is_handed_back_to_the_table(): void
    {
        self::assertNull($this->database->query_rows(array(
            'search'      => 'Body text 5',
            'search_keys' => array('body'),
            'filters'     => array(),
            'page'        => 1,
            'per_page'    => 50,
            'order'       => 'asc',
        )));

        $_GET = array('wps_search' => 'Body text 5');

        self::assertSame(array(array('mail-05'), '1 item'), $this->listing($this->table($this->database, array('body'))));
    }
}
