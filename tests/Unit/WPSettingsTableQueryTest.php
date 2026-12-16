<?php

namespace BGoewert\WP_Settings\Tests\Unit;

use BGoewert\WP_Settings\WP_Settings_Table;
use BGoewert\WP_Settings\WP_Settings_Table_Option_Storage;
use BGoewert\WP_Settings\WP_Settings_Table_Queryable_Storage;
use DOMDocument;
use DOMXPath;
use WP_Settings_TestCase;

/**
 * Adapter that answers the query itself, or hands it back with null.
 */
class Recording_Queryable_Storage extends WP_Settings_Table_Option_Storage implements WP_Settings_Table_Queryable_Storage
{
    /** @var array[] Every query received. */
    public $queries = array();

    /** @var array|null What query_rows() answers. */
    public $answer;

    public function query_rows(array $query)
    {
        $this->queries[] = $query;
        return $this->answer;
    }
}

class Query_Test_Table extends WP_Settings_Table
{
    public function test_query_response(array $source)
    {
        return $this->query_response($source);
    }
}

class WPSettingsTableQueryTest extends WP_Settings_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_GET  = array();
        $_POST = array();
    }

    protected function tearDown(): void
    {
        $_GET  = array();
        $_POST = array();
        parent::tearDown();
    }

    private function mail_rows(int $count = 3): array
    {
        $templates = array('welcome', 'newsletter', 'reset');
        $rows      = array();

        for ($i = 1; $i <= $count; $i++) {
            $id        = 'mail-' . $i;
            $rows[$id] = array(
                'id'        => $id,
                'recipient' => "member{$i}@example.com",
                'subject'   => "Subject {$i}",
                'template'  => $templates[($i - 1) % 3],
                'body'      => "Body text {$i}",
                'enabled'   => $i % 2 === 1,
            );
        }

        return $rows;
    }

    private function make_table(array $args = array(), ?array $rows = null): Query_Test_Table
    {
        $this->setOption('my-plugin_mail_log', $rows ?? $this->mail_rows());

        $table = new Query_Test_Table(array_merge(
            array(
                'id'      => 'mail_log',
                'tab'     => 'mail',
                'title'   => 'Email log',
                'columns' => array(
                    array('key' => 'recipient', 'label' => 'Recipient'),
                    array('key' => 'subject', 'label' => 'Subject'),
                    array('key' => 'template', 'label' => 'Template'),
                ),
            ),
            $args
        ));
        $table->set_text_domain('my-plugin');

        return $table;
    }

    private function render(WP_Settings_Table $table): DOMXPath
    {
        ob_start();
        $table->render('my-plugin', 'mail');
        return $this->xpath((string) ob_get_clean());
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        return new DOMXPath($doc);
    }

    /** @return string[] Row ids listed in the table body, in order. */
    private function listed(DOMXPath $xpath): array
    {
        $ids = array();
        foreach ($xpath->query('//tbody/tr[@data-row-id]') as $tr) {
            $ids[] = $tr->getAttribute('data-row-id');
        }
        return $ids;
    }

    private function status_text(DOMXPath $xpath): string
    {
        $status = $xpath->query('//*[@role="status"]');
        return $status->length === 1 ? trim($status->item(0)->textContent) : '';
    }

    public function test_a_read_only_table_renders_no_write_controls(): void
    {
        $xpath = $this->render($this->make_table(array('read_only' => true)));

        $this->assertSame(array('mail-1', 'mail-2', 'mail-3'), $this->listed($xpath));
        $this->assertSame(0, $xpath->query('//input[@type="checkbox"]')->length);
        $this->assertSame(0, $xpath->query('//button')->length);
        $this->assertSame(0, $xpath->query('//a[contains(@class,"wps-edit-row")]')->length);
        $this->assertSame(0, $xpath->query('//form[@method="post"]')->length);
        $this->assertSame(0, $xpath->query('//*[contains(@class,"wps-modal")]')->length);
        $this->assertSame(0, $xpath->query('//th[normalize-space()="Actions"]')->length);
    }

    public function test_a_read_only_status_column_is_text(): void
    {
        $table = $this->make_table(array(
            'read_only' => true,
            'columns'   => array(array('key' => 'status', 'label' => 'Status', 'type' => 'status')),
        ));

        $xpath = $this->render($table);

        $this->assertSame(0, $xpath->query('//button')->length);
        $this->assertSame('Enabled', trim($xpath->query('//tbody/tr[1]/td[1]')->item(0)->textContent));
    }

    public function test_a_read_only_table_refuses_an_ajax_delete(): void
    {
        $table = $this->make_table(array('read_only' => true));
        $_POST = array('nonce' => 'n', 'subaction' => 'delete', 'row_id' => 'mail-1');

        $table->ajax_handler();

        $this->assertArrayHasKey('mail-1', $this->getOption('my-plugin_mail_log'));
    }

    public function test_a_read_only_table_refuses_an_ajax_bulk_status_change(): void
    {
        $table = $this->make_table(array('read_only' => true));
        $_POST = array('nonce' => 'n', 'subaction' => 'bulk', 'bulk_action' => 'disabled', 'selected' => array('mail-1'));

        $table->ajax_handler();

        $this->assertTrue($this->getOption('my-plugin_mail_log')['mail-1']['enabled']);
    }

    public function test_an_editable_table_without_query_arguments_renders_as_before(): void
    {
        $xpath = $this->render($this->make_table());

        $this->assertSame(0, $xpath->query('//*[@role="status"]')->length);
        $this->assertSame(0, $xpath->query('//form[@method="get"]')->length);
        $this->assertSame(1, $xpath->query('//button[contains(@class,"wps-add-row")]')->length);
        $this->assertSame(3, $xpath->query('//tbody//a[contains(@class,"wps-edit-row")]')->length);
    }

    public function test_a_search_matches_a_declared_key_case_insensitively(): void
    {
        $_GET['wps_search'] = 'MEMBER2@';

        $xpath = $this->render($this->make_table(array('search' => array('recipient', 'subject'))));

        $this->assertSame(array('mail-2'), $this->listed($xpath));
    }

    public function test_a_search_ignores_keys_it_does_not_name(): void
    {
        $_GET['wps_search'] = 'Body text 2';

        $xpath = $this->render($this->make_table(array('search' => array('recipient', 'subject'))));

        $this->assertSame(array(), $this->listed($xpath));
        $this->assertStringContainsString('No items match', $xpath->query('//tbody')->item(0)->textContent);
    }

    public function test_a_search_matches_an_array_value_as_its_joined_items(): void
    {
        $rows = $this->mail_rows(2);
        $rows['mail-2']['recipient'] = array('a@example.com', 'b@example.com');
        $_GET['wps_search'] = 'a@example.com, b@';

        $xpath = $this->render($this->make_table(array('search' => array('recipient')), $rows));

        $this->assertSame(array('mail-2'), $this->listed($xpath));
    }

    public function test_the_search_box_is_labeled_and_keeps_its_value(): void
    {
        $_GET['wps_search'] = 'member';

        $xpath = $this->render($this->make_table(array('search' => array('recipient'))));

        $input = $xpath->query('//form[@method="get"]//input[@type="search"]')->item(0);
        $this->assertNotNull($input);
        $this->assertSame('member', $input->getAttribute('value'));
        $this->assertSame(1, $xpath->query('//label[@for="' . $input->getAttribute('id') . '"]')->length);
    }

    public function test_without_search_keys_no_search_box_renders_and_a_search_is_ignored(): void
    {
        $_GET['wps_search'] = 'member2';

        $xpath = $this->render($this->make_table(array('per_page' => 10)));

        $this->assertSame(0, $xpath->query('//input[@type="search"]')->length);
        $this->assertCount(3, $this->listed($xpath));
    }

    public function test_a_filter_keeps_rows_with_the_chosen_value(): void
    {
        $_GET['wps_filter'] = array('template' => 'welcome');

        $xpath = $this->render($this->make_table(
            array('filters' => array('template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome', 'reset' => 'Reset')))),
            $this->mail_rows(6)
        ));

        $this->assertSame(array('mail-1', 'mail-4'), $this->listed($xpath));

        $select = $xpath->query('//form[@method="get"]//select')->item(0);
        $this->assertSame(1, $xpath->query('//label[@for="' . $select->getAttribute('id') . '"]')->length);
        $this->assertSame('welcome', $xpath->query('.//option[@selected]', $select)->item(0)->getAttribute('value'));
        $this->assertSame('', $xpath->query('.//option[1]', $select)->item(0)->getAttribute('value'));
    }

    public function test_a_filter_value_not_among_its_options_is_ignored(): void
    {
        $_GET['wps_filter'] = array('template' => 'newsletter');

        $xpath = $this->render($this->make_table(
            array('filters' => array('template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome'))))
        ));

        $this->assertCount(3, $this->listed($xpath));
    }

    public function test_a_filter_on_an_undeclared_key_is_ignored(): void
    {
        $_GET['wps_filter'] = array('recipient' => 'member1@example.com');

        $xpath = $this->render($this->make_table(
            array('filters' => array('template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome'))))
        ));

        $this->assertCount(3, $this->listed($xpath));
    }

    public function test_filter_options_may_come_from_a_closure(): void
    {
        $_GET['wps_filter'] = array('template' => 'reset');

        $xpath = $this->render($this->make_table(array(
            'filters' => array('template' => array('label' => 'Template', 'options' => function () {
                return array('reset' => 'Reset');
            })),
        )));

        $this->assertSame(array('mail-3'), $this->listed($xpath));
    }

    public function test_a_status_filter_compares_the_normalized_status(): void
    {
        $_GET['wps_filter'] = array('enabled' => 'disabled');

        $xpath = $this->render($this->make_table(array(
            'filters' => array('enabled' => array('label' => 'Status', 'options' => array('enabled' => 'Enabled', 'disabled' => 'Disabled'))),
        )));

        $this->assertSame(array('mail-2'), $this->listed($xpath));
    }

    public function test_rows_are_paged(): void
    {
        $_GET['wps_paged'] = '2';

        $xpath = $this->render($this->make_table(array('per_page' => 50), $this->mail_rows(120)));

        $listed = $this->listed($xpath);
        $this->assertCount(50, $listed);
        $this->assertSame('mail-51', $listed[0]);
        $this->assertSame('mail-100', $listed[49]);
        $this->assertStringContainsString('Page 2 of 3', $xpath->query('//nav')->item(0)->textContent);
    }

    public function test_a_page_past_the_end_lists_the_last_page(): void
    {
        $_GET['wps_search'] = 'Subject 1';
        $_GET['wps_paged']  = '3';

        // Subject 1, 10..19: eleven rows.
        $xpath = $this->render($this->make_table(array('per_page' => 50, 'search' => array('subject')), $this->mail_rows(30)));

        $this->assertCount(11, $this->listed($xpath));
        $this->assertStringContainsString('Page 1 of 1', $xpath->query('//nav')->item(0)->textContent);
    }

    public function test_page_links_keep_the_search_and_filters(): void
    {
        $_GET = array(
            'page'       => 'my-plugin',
            'tab'        => 'mail',
            'wps_search' => 'example',
            'wps_filter' => array('template' => 'welcome'),
        );

        $xpath = $this->render($this->make_table(
            array(
                'per_page' => 2,
                'search'   => array('recipient'),
                'filters'  => array('template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome'))),
            ),
            $this->mail_rows(12)
        ));

        $next = $xpath->query('//nav//a[@data-page="2"]')->item(0);
        $this->assertNotNull($next);
        parse_str((string) parse_url($next->getAttribute('href'), PHP_URL_QUERY), $query);
        $this->assertSame('example', $query['wps_search']);
        $this->assertSame(array('template' => 'welcome'), $query['wps_filter']);
        $this->assertSame('2', $query['wps_paged']);
        $this->assertSame('mail', $query['tab']);
    }

    public function test_the_first_page_has_no_previous_link_and_the_last_no_next(): void
    {
        $_GET['wps_paged'] = '1';
        $xpath = $this->render($this->make_table(array('per_page' => 2), $this->mail_rows(4)));
        $this->assertSame(0, $xpath->query('//nav//a[@rel="prev"]')->length);
        $this->assertSame('2', $xpath->query('//nav//a[@rel="next"]')->item(0)->getAttribute('data-page'));

        $_GET['wps_paged'] = '2';
        $xpath = $this->render($this->make_table(array('per_page' => 2), $this->mail_rows(4)));
        $this->assertSame(0, $xpath->query('//nav//a[@rel="next"]')->length);
        $this->assertSame('1', $xpath->query('//nav//a[@rel="prev"]')->item(0)->getAttribute('data-page'));
    }

    public function test_desc_order_lists_the_newest_first(): void
    {
        $xpath = $this->render($this->make_table(array('order' => 'desc', 'per_page' => 2), $this->mail_rows(5)));

        $this->assertSame(array('mail-5', 'mail-4'), $this->listed($xpath));
    }

    public function test_the_status_line_announces_the_count(): void
    {
        $_GET['wps_search'] = 'member1';

        $xpath = $this->render($this->make_table(array('search' => array('recipient')), $this->mail_rows(12)));

        // member1, member10, member11, member12.
        $this->assertSame('4 items', $this->status_text($xpath));
    }

    public function test_the_status_line_says_one_item_in_the_singular(): void
    {
        $_GET['wps_search'] = 'member2';

        $xpath = $this->render($this->make_table(array('search' => array('recipient'))));

        $this->assertSame('1 item', $this->status_text($xpath));
    }

    public function test_the_search_form_carries_the_pages_other_arguments(): void
    {
        $_GET = array(
            'post_type'  => 'support_ticket',
            'page'       => 'my-plugin',
            'tab'        => 'mail',
            'wps_search' => 'x',
            'wps_paged'  => '2',
            'saved'      => '1',
        );

        $xpath = $this->render($this->make_table(array('search' => array('recipient'))));

        $hidden = array();
        foreach ($xpath->query('//form[@method="get"]//input[@type="hidden"]') as $input) {
            $hidden[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        $this->assertSame(array('post_type' => 'support_ticket', 'page' => 'my-plugin', 'tab' => 'mail'), $hidden);
    }

    public function test_a_paged_table_does_not_offer_client_side_sorting(): void
    {
        $xpath = $this->render($this->make_table(array('per_page' => 2)));

        $this->assertSame(0, $xpath->query('//th[@data-sort-key]')->length);
    }

    public function test_a_queryable_adapter_receives_the_query_and_its_rows_render(): void
    {
        $storage         = new Recording_Queryable_Storage('unused');
        $storage->answer = array(
            'rows'  => array('db-7' => array('id' => 'db-7', 'recipient' => 'x@example.com')),
            'total' => 61,
        );

        $_GET = array('wps_search' => 'x@', 'wps_filter' => array('template' => 'welcome'), 'wps_paged' => '2');

        $xpath = $this->render($this->make_table(array(
            'storage'  => $storage,
            'search'   => array('recipient', 'subject'),
            'filters'  => array('template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome'))),
            'per_page' => 50,
            'order'    => 'desc',
        )));

        $this->assertSame(array('db-7'), $this->listed($xpath));
        $this->assertSame('61 items', $this->status_text($xpath));
        $this->assertSame(
            array(
                'search'      => 'x@',
                'search_keys' => array('recipient', 'subject'),
                'filters'     => array('template' => 'welcome'),
                'page'        => 2,
                'per_page'    => 50,
                'order'       => 'desc',
            ),
            $storage->queries[0]
        );
    }

    public function test_a_queryable_adapter_answering_null_is_filtered_in_php(): void
    {
        $storage = new Recording_Queryable_Storage('my-plugin_mail_log');
        $this->setOption('my-plugin_mail_log', $this->mail_rows());
        $_GET['wps_search'] = 'member3';

        $table = new WP_Settings_Table(array(
            'id'      => 'mail_log',
            'storage' => $storage,
            'search'  => array('recipient'),
            'columns' => array(array('key' => 'recipient', 'label' => 'Recipient')),
        ));
        $table->set_text_domain('my-plugin');

        $xpath = $this->render($table);

        $this->assertCount(1, $storage->queries);
        $this->assertSame(array('mail-3'), $this->listed($xpath));
    }

    public function test_the_query_response_renders_the_results_and_the_count(): void
    {
        $table = $this->make_table(array('read_only' => true, 'search' => array('recipient'), 'per_page' => 50));

        $response = $table->test_query_response(array('wps_search' => 'member2'));

        $xpath = $this->xpath($response['html']);
        $this->assertSame(array('mail-2'), $this->listed($xpath));
        $this->assertSame('1 item', $response['message']);
        $this->assertSame(1, $response['total']);
        $this->assertArrayNotHasKey('rows', $response);
    }

    public function test_an_editable_query_response_carries_the_rows_the_modal_edits(): void
    {
        $table = $this->make_table(array('search' => array('recipient')));

        $response = $table->test_query_response(array('wps_search' => 'member2'));

        $this->assertSame(array('mail-2'), array_keys($response['rows']));
    }

    /** The accessible name of the control a label is bound to by id. */
    private function label_for(DOMXPath $xpath, string $control_xpath): string
    {
        $control = $xpath->query($control_xpath)->item(0);
        $this->assertNotNull($control, $control_xpath);
        $label = $xpath->query('//label[@for="' . $control->getAttribute('id') . '"]');
        $this->assertSame(1, $label->length);
        return trim($label->item(0)->textContent);
    }

    public function test_every_query_control_is_named(): void
    {
        $xpath = $this->render($this->make_table(array(
            'search'  => array('recipient'),
            'filters' => array(
                'template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome')),
                'channel'  => array('options' => array('smtp' => 'SMTP')),
            ),
        )));

        $this->assertSame('Search', $this->label_for($xpath, '//input[@type="search"]'));
        $this->assertSame('Template', $this->label_for($xpath, '//select[@name="wps_filter[template]"]'));
        $this->assertSame('Channel', $this->label_for($xpath, '//select[@name="wps_filter[channel]"]'));
        $this->assertSame('All', trim($xpath->query('//select[@name="wps_filter[template]"]/option[@value=""]')->item(0)->textContent));
        $this->assertSame('Welcome', trim($xpath->query('//option[@value="welcome"]')->item(0)->textContent));
        $this->assertSame('Filter', trim($xpath->query('//form[@method="get"]//button[@type="submit"]')->item(0)->textContent));
    }

    public function test_page_links_are_named_for_screen_readers(): void
    {
        $_GET['wps_paged'] = '2';

        $xpath = $this->render($this->make_table(array('per_page' => 1)));

        $links = array();
        foreach ($xpath->query('//nav[@aria-label="Email log pages"]//a') as $link) {
            // The glyph is hidden, so the screen-reader text is the whole name.
            $hidden = $xpath->query('.//*[@aria-hidden="true"]', $link)->item(0);
            $name   = trim(str_replace($hidden->textContent, '', $link->textContent));

            $links[] = $name . ' → ' . $link->getAttribute('data-page');
        }

        $this->assertSame(array('First page → 1', 'Previous page → 1', 'Next page → 3', 'Last page → 3'), $links);
    }

    public function test_a_search_with_surrounding_spaces_still_matches(): void
    {
        $_GET['wps_search'] = '  member2  ';

        $xpath = $this->render($this->make_table(array('search' => array('recipient'))));

        $this->assertSame(array('mail-2'), $this->listed($xpath));
    }

    public function test_a_search_ignores_case_beyond_ascii(): void
    {
        $rows = $this->mail_rows(2);
        $rows['mail-2']['recipient'] = 'Émile@example.com';
        $_GET['wps_search'] = 'émile';

        $xpath = $this->render($this->make_table(array('search' => array('recipient')), $rows));

        $this->assertSame(array('mail-2'), $this->listed($xpath));
    }

    public function test_a_second_filter_applies_when_the_first_is_unset(): void
    {
        $_GET['wps_filter'] = array('enabled' => 'enabled');

        $xpath = $this->render($this->make_table(array(
            'filters' => array(
                'template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome')),
                'enabled'  => array('label' => 'Status', 'options' => array('enabled' => 'Enabled', 'disabled' => 'Disabled')),
            ),
        )));

        $this->assertSame(array('mail-1', 'mail-3'), $this->listed($xpath));
    }

    public function test_a_boolean_filter_on_another_key_compares_one_and_zero(): void
    {
        $rows = $this->mail_rows();
        $rows['mail-2']['opened'] = true;
        $rows['mail-3']['opened'] = false;
        $_GET['wps_filter'] = array('opened' => '1');

        $xpath = $this->render($this->make_table(
            array('filters' => array('opened' => array('label' => 'Opened', 'options' => array('1' => 'Yes', '0' => 'No')))),
            $rows
        ));

        $this->assertSame(array('mail-2'), $this->listed($xpath));
    }

    public function test_page_zero_lists_the_first_page(): void
    {
        $_GET['wps_paged'] = '0';

        $xpath = $this->render($this->make_table(array('per_page' => 3), $this->mail_rows(7)));

        $this->assertSame(array('mail-1', 'mail-2', 'mail-3'), $this->listed($xpath));
        $this->assertStringContainsString('Page 1 of 3', $xpath->query('//nav')->item(0)->textContent);
    }

    public function test_paging_alone_announces_the_count(): void
    {
        $xpath = $this->render($this->make_table(array('per_page' => 2)));

        $this->assertSame('3 items', $this->status_text($xpath));
    }

    public function test_page_links_drop_the_save_notice_arguments(): void
    {
        $_GET = array('page' => 'my-plugin', 'tab' => 'mail', 'wps_table' => 'mail_log', 'saved' => '1', 'edit' => 'mail-1');

        $xpath = $this->render($this->make_table(array('per_page' => 2)));

        parse_str((string) parse_url($xpath->query('//nav//a[@rel="next"]')->item(0)->getAttribute('href'), PHP_URL_QUERY), $query);
        $this->assertSame(array('page' => 'my-plugin', 'tab' => 'mail', 'wps_paged' => '2'), $query);
    }

    public function test_an_empty_read_only_table_says_it_has_no_items(): void
    {
        $xpath = $this->render($this->make_table(
            array('read_only' => true, 'filters' => array('template' => array('label' => 'Template', 'options' => array('welcome' => 'Welcome')))),
            array()
        ));

        $this->assertSame('No items found.', trim($xpath->query('//tbody/tr/td')->item(0)->textContent));
    }

    public function test_an_editable_table_still_renders_its_modal_and_fallback_form(): void
    {
        $_GET['edit'] = 'mail-2';

        $table = $this->make_table(array(
            'per_page' => 1,
            'fields'   => array(new \BGoewert\WP_Settings\WP_Setting('recipient', 'Recipient', 'text', 'mail', 'mail')),
        ));

        ob_start();
        $table->render('my-plugin', 'mail');
        $html  = (string) ob_get_clean();
        $xpath = $this->xpath($html);

        $this->assertSame(1, $xpath->query('//*[contains(@class,"wps-modal-form")]')->length);
        // The row being edited is off this page, and is still loaded into the form.
        $this->assertSame('mail-2', $xpath->query('//*[contains(@class,"wps-fallback-form")]//input[@name="row_id"]')->item(0)->getAttribute('value'));
        $this->assertStringContainsString('"mail-1"', $html);
        $this->assertStringNotContainsString('"mail-3"', $html);
    }
}
