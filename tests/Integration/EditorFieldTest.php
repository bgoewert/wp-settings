<?php

declare(strict_types=1);

namespace BGoewert\WP_Settings\Tests\Integration;

use BGoewert\WP_Settings\WP_Editor_Field;
use PHPUnit\Framework\Attributes\Group;
use Seiler\Test\IntegrationTestCase;

/**
 * The harness's `wps_ticket` editor fields against real WordPress: REST, meta registration and wp_insert_post().
 *
 * The harness declares a required one-term `wps_section` and a required `_wps_ticket_priority` select.
 */
#[Group('integration')]
final class EditorFieldTest extends IntegrationTestCase
{
    protected bool $runInIntegration = true;

    /** @var int[] */
    private array $posts = [];

    private int $hardware;

    private int $software;

    protected function setUp(): void
    {
        parent::setUp();

        wp_set_current_user(1);
        $this->hardware = (int) get_term_by('name', 'Hardware', 'wps_section')->term_id;
        $this->software = (int) get_term_by('name', 'Software', 'wps_section')->term_id;
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $id) {
            wp_delete_post($id, true);
        }
        delete_transient('wp_settings_editor_field_notice_1');
        parent::tearDown();
    }

    private function draft(): int
    {
        $id = (int) wp_insert_post(['post_type' => 'wps_ticket', 'post_title' => 'Ticket', 'post_status' => 'draft']);
        $this->posts[] = $id;

        return $id;
    }

    /**
     * @param array<string,mixed> $body
     */
    private function save(int $id, array $body): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', '/wp/v2/wps_ticket/' . $id);
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode($body));

        return rest_do_request($request);
    }

    public function testARestPublishWithoutRequiredValuesIsRefusedAndWritesNothing(): void
    {
        $id = $this->draft();

        $response = $this->save($id, ['status' => 'publish', 'title' => 'Changed']);

        $this->assertSame(400, $response->get_status());
        $this->assertSame(WP_Editor_Field::ERROR_CODE, $response->get_data()['code']);
        $this->assertStringContainsString('Section is required to publish.', $response->get_data()['message']);
        $this->assertStringContainsString('Priority is required to publish.', $response->get_data()['message']);
        $this->assertSame(['wps_section', '_wps_ticket_priority'], $response->get_data()['data']['fields']);
        $this->assertSame('draft', get_post_status($id));
        $this->assertSame('Ticket', get_the_title($id));
    }

    public function testARestPublishCarryingTheValuesInTheSameRequestIsAccepted(): void
    {
        $id = $this->draft();

        $response = $this->save($id, [
            'status'      => 'publish',
            'wps_section' => [$this->hardware],
            'meta'        => ['_wps_ticket_priority' => 'high'],
        ]);

        $this->assertSame(200, $response->get_status());
        $this->assertSame('publish', get_post_status($id));
        $this->assertSame([$this->hardware], wp_get_object_terms($id, 'wps_section', ['fields' => 'ids']));
        $this->assertSame('high', get_post_meta($id, '_wps_ticket_priority', true));
    }

    public function testARestPublishUsesValuesAlreadyStored(): void
    {
        $id = $this->draft();
        wp_set_object_terms($id, [$this->software], 'wps_section');
        update_post_meta($id, '_wps_ticket_priority', 'low');

        $this->assertSame(200, $this->save($id, ['status' => 'publish'])->get_status());
    }

    public function testARestPublishCarryingTwoTermsIsRefused(): void
    {
        $id = $this->draft();

        $response = $this->save($id, [
            'status'      => 'publish',
            'wps_section' => [$this->hardware, $this->software],
            'meta'        => ['_wps_ticket_priority' => 'high'],
        ]);

        $this->assertSame(400, $response->get_status());
        $this->assertSame('Choose one Section, then publish again.', $response->get_data()['message']);
        $this->assertSame([], wp_get_object_terms($id, 'wps_section', ['fields' => 'ids']));
    }

    public function testARestPublishCarryingOnlyANonexistentTermIsRefused(): void
    {
        $id = $this->draft();

        $response = $this->save($id, [
            'status'      => 'publish',
            'wps_section' => [999999],
            'meta'        => ['_wps_ticket_priority' => 'high'],
        ]);

        $this->assertNotSame(200, $response->get_status());
        $this->assertSame('draft', get_post_status($id));
        $this->assertSame([], wp_get_object_terms($id, 'wps_section', ['fields' => 'ids']));
    }

    public function testARestPublishCarryingOneTermTwiceIsAccepted(): void
    {
        $id = $this->draft();

        $response = $this->save($id, [
            'status'      => 'publish',
            'wps_section' => [$this->hardware, $this->hardware],
            'meta'        => ['_wps_ticket_priority' => 'high'],
        ]);

        $this->assertSame(200, $response->get_status());
        $this->assertSame([$this->hardware], wp_get_object_terms($id, 'wps_section', ['fields' => 'ids']));
    }

    public function testAClassicPublishWithANonexistentTermIsStoredAsADraft(): void
    {
        $id = (int) wp_insert_post([
            'post_type'   => 'wps_ticket',
            'post_title'  => 'Classic',
            'post_status' => 'publish',
            'tax_input'   => ['wps_section' => ['0', '999999']],
            'meta_input'  => ['_wps_ticket_priority' => 'low'],
        ]);
        $this->posts[] = $id;

        $this->assertSame('draft', get_post_status($id));
    }

    public function testClassicTermsFromAUserWhoCannotAssignThemAreNotCounted(): void
    {
        $author = wp_insert_user(['user_login' => 'wps_auth_' . wp_generate_password(6, false), 'user_pass' => wp_generate_password(), 'role' => 'author']);
        get_taxonomy('wps_section')->cap->assign_terms = 'manage_options';
        wp_set_current_user($author);

        $id = (int) wp_insert_post([
            'post_type'   => 'wps_ticket',
            'post_title'  => 'Classic',
            'post_status' => 'publish',
            'tax_input'   => ['wps_section' => [(string) $this->hardware]],
            'meta_input'  => ['_wps_ticket_priority' => 'low'],
        ]);
        $this->posts[] = $id;

        get_taxonomy('wps_section')->cap->assign_terms = 'edit_posts';
        wp_set_current_user(1);
        wp_delete_user($author);
        $this->assertSame('draft', get_post_status($id));
    }

    public function testARestDraftSaveWithoutRequiredValuesIsAccepted(): void
    {
        $id = $this->draft();

        $this->assertSame(200, $this->save($id, ['title' => 'Still a draft'])->get_status());
    }

    public function testRemovingARequiredValueFromAPublishedPostIsRefused(): void
    {
        $id = $this->draft();
        $this->assertSame(200, $this->save($id, ['status' => 'publish', 'wps_section' => [$this->hardware], 'meta' => ['_wps_ticket_priority' => 'high']])->get_status());

        $response = $this->save($id, ['wps_section' => []]);

        $this->assertSame(400, $response->get_status());
        $this->assertSame(['wps_section'], $response->get_data()['data']['fields']);
        $this->assertSame([$this->hardware], wp_get_object_terms($id, 'wps_section', ['fields' => 'ids']));
    }

    public function testASelectStoresOnlyADeclaredOption(): void
    {
        $id = $this->draft();

        $this->save($id, ['meta' => ['_wps_ticket_priority' => 'high']]);
        $this->assertSame('high', get_post_meta($id, '_wps_ticket_priority', true));

        $this->save($id, ['meta' => ['_wps_ticket_priority' => 'urgent']]);
        $this->assertSame('', get_post_meta($id, '_wps_ticket_priority', true));
    }

    public function testMetaTypesRoundTripThroughRest(): void
    {
        $id = $this->draft();

        $this->save($id, ['meta' => [
            '_wps_ticket_reference' => '<b>REF-1</b>',
            '_wps_ticket_seats'     => 12,
            '_wps_ticket_urgent'    => true,
            '_wps_ticket_cover'     => 0,
        ]]);

        $request = new \WP_REST_Request('GET', '/wp/v2/wps_ticket/' . $id);
        $request->set_param('context', 'edit');
        $meta = rest_do_request($request)->get_data()['meta'];

        $this->assertSame('REF-1', $meta['_wps_ticket_reference']);
        $this->assertSame(12, $meta['_wps_ticket_seats']);
        $this->assertTrue($meta['_wps_ticket_urgent']);
    }

    public function testMetaIsNotWritableByAUserWhoCannotEditThePost(): void
    {
        $id = $this->draft();
        $subscriber = wp_insert_user(['user_login' => 'wps_sub_' . wp_generate_password(6, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        wp_set_current_user($subscriber);

        $response = $this->save($id, ['meta' => ['_wps_ticket_priority' => 'high']]);

        wp_set_current_user(1);
        wp_delete_user($subscriber);
        $this->assertGreaterThanOrEqual(400, $response->get_status());
        $this->assertSame('', get_post_meta($id, '_wps_ticket_priority', true));
    }

    public function testMetaIsLeftOutOfAPublishedPostsPublicView(): void
    {
        $id = $this->draft();
        $this->save($id, ['status' => 'publish', 'wps_section' => [$this->hardware], 'meta' => ['_wps_ticket_priority' => 'high']]);
        wp_set_current_user(0);

        $response = rest_do_request(new \WP_REST_Request('GET', '/wp/v2/wps_ticket/' . $id));

        wp_set_current_user(1);
        $this->assertSame(200, $response->get_status());
        $this->assertArrayNotHasKey('_wps_ticket_priority', (array) ($response->get_data()['meta'] ?? []));
    }

    public function testAPrivateTaxonomyIsNotOpenedToRest(): void
    {
        // The field is declared after init, so it warns that the taxonomy is not in REST yet.
        add_filter('doing_it_wrong_trigger_error', '__return_false');
        new WP_Editor_Field(['post_type' => 'wps_ticket', 'taxonomy' => 'wps_private', 'type' => 'single_term', 'label' => 'Private']);
        register_taxonomy('wps_private', 'wps_ticket', ['public' => false]);

        $this->assertFalse(get_taxonomy('wps_private')->show_in_rest);
        unregister_taxonomy('wps_private');
        remove_filter('doing_it_wrong_trigger_error', '__return_false');
    }

    public function testTheTaxonomyIsOpenedToRest(): void
    {
        $this->assertTrue(get_taxonomy('wps_section')->show_in_rest);
    }

    public function testAClassicPublishWithoutRequiredValuesIsStoredAsADraftWithANotice(): void
    {
        $id = (int) wp_insert_post(['post_type' => 'wps_ticket', 'post_title' => 'Classic', 'post_status' => 'publish', 'tax_input' => ['wps_section' => ['0']]]);
        $this->posts[] = $id;

        $this->assertSame('draft', get_post_status($id));

        ob_start();
        WP_Editor_Field::print_notice();
        $notice = (string) ob_get_clean();

        $this->assertStringContainsString('Section is required to publish.', $notice);
        $this->assertStringContainsString('Priority is required to publish.', $notice);

        ob_start();
        WP_Editor_Field::print_notice();
        $this->assertSame('', ob_get_clean(), 'The notice shows once.');
    }

    public function testAClassicPublishWithTheValuesIsPublished(): void
    {
        $id = (int) wp_insert_post([
            'post_type'   => 'wps_ticket',
            'post_title'  => 'Classic',
            'post_status' => 'publish',
            'tax_input'   => ['wps_section' => ['0', (string) $this->hardware]],
            'meta_input'  => ['_wps_ticket_priority' => 'low'],
        ]);
        $this->posts[] = $id;

        $this->assertSame('publish', get_post_status($id));
    }

    public function testTheEditorScriptLoadsOnlyForThePostTypeWithItsConfig(): void
    {
        $handle = WP_Editor_Field::handle();

        set_current_screen('post');
        WP_Editor_Field::enqueue();
        $this->assertFalse(wp_script_is($handle, 'enqueued'));

        set_current_screen('wps_ticket');
        WP_Editor_Field::enqueue();

        $this->assertTrue(wp_script_is($handle, 'enqueued'));
        $this->assertTrue(wp_style_is($handle, 'enqueued'));
        $before = implode('', (array) wp_scripts()->get_data($handle, 'before'));
        $this->assertStringContainsString('window.wpSettingsEditorFields["' . $handle . '"]', $before);
        $this->assertStringContainsString('"postType":"wps_ticket"', $before);

        wp_dequeue_script($handle);
        wp_dequeue_style($handle);
    }

    public function testARestPublishCarryingASelectValueThatIsNoOptionIsRefused(): void
    {
        $id = $this->draft();

        $response = $this->save($id, [
            'status'      => 'publish',
            'wps_section' => [$this->hardware],
            'meta'        => ['_wps_ticket_priority' => 'bogus'],
        ]);

        $this->assertSame(400, $response->get_status());
        $this->assertSame('Priority is required to publish.', $response->get_data()['message']);
        $this->assertSame('draft', get_post_status($id));
    }

    public function testAClassicPublishWithASelectValueThatIsNoOptionIsStoredAsADraft(): void
    {
        $id = (int) wp_insert_post([
            'post_type'   => 'wps_ticket',
            'post_title'  => 'Classic',
            'post_status' => 'publish',
            'tax_input'   => ['wps_section' => [$this->hardware]],
            'meta_input'  => ['_wps_ticket_priority' => 'bogus'],
        ]);
        $this->posts[] = $id;

        $this->assertSame('draft', get_post_status($id));
    }

    /**
     * A post type with a required text and a required media field, which the harness does not declare.
     */
    private function probe(): int
    {
        static $declared = false;
        if (!$declared) {
            register_post_type('wps_probe', ['public' => true, 'show_in_rest' => true, 'supports' => ['title', 'custom-fields']]);
            new WP_Editor_Field(['post_type' => 'wps_probe', 'meta' => '_wps_probe_code', 'type' => 'text', 'label' => 'Code', 'required' => 'publish']);
            new WP_Editor_Field(['post_type' => 'wps_probe', 'meta' => '_wps_probe_cover', 'type' => 'media', 'label' => 'Cover', 'required' => 'publish']);
            // The REST server built its routes before this post type existed.
            $GLOBALS['wp_rest_server'] = null;
            $declared = true;
        }
        $id = (int) wp_insert_post(['post_type' => 'wps_probe', 'post_title' => 'Probe', 'post_status' => 'draft']);
        $this->posts[] = $id;

        return $id;
    }

    /**
     * @param array<string,mixed> $meta
     */
    private function publishProbe(int $id, array $meta): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', '/wp/v2/wps_probe/' . $id);
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['status' => 'publish', 'meta' => $meta]));

        return rest_do_request($request);
    }

    private function attachment(): int
    {
        $id = (int) wp_insert_attachment(['post_title' => 'Cover', 'post_mime_type' => 'image/png', 'post_status' => 'inherit']);
        $this->posts[] = $id;

        return $id;
    }

    public function testARequiredTextThatIsOnlyMarkupIsRefused(): void
    {
        $id = $this->probe();

        $response = $this->publishProbe($id, ['_wps_probe_code' => '<b></b>', '_wps_probe_cover' => $this->attachment()]);

        $this->assertSame(400, $response->get_status());
        $this->assertSame('Code is required to publish.', $response->get_data()['message']);
        $this->assertSame('draft', get_post_status($id));
    }

    public function testARequiredMediaThatIsNoAttachmentIsRefused(): void
    {
        $id   = $this->probe();
        $post = $this->draft();

        foreach ([999999, $post] as $cover) {
            $response = $this->publishProbe($id, ['_wps_probe_code' => 'A1', '_wps_probe_cover' => $cover]);

            $this->assertSame(400, $response->get_status(), "cover $cover");
            $this->assertSame('Cover is required to publish.', $response->get_data()['message']);
            $this->assertSame('draft', get_post_status($id));
        }
    }

    public function testRequiredTextAndMediaWithRealValuesArePublished(): void
    {
        $id    = $this->probe();
        $cover = $this->attachment();

        $response = $this->publishProbe($id, ['_wps_probe_code' => 'A1', '_wps_probe_cover' => $cover]);

        $this->assertSame(200, $response->get_status());
        $this->assertSame('publish', get_post_status($id));
        $this->assertSame($cover, (int) get_post_meta($id, '_wps_probe_cover', true));
    }

    public function testGetReadsEachMetaFieldTypedByItsType(): void
    {
        $id    = $this->draft();
        $cover = $this->attachment();
        update_post_meta($id, '_wps_ticket_priority', 'high');
        update_post_meta($id, '_wps_ticket_reference', 'RMA-7');
        update_post_meta($id, '_wps_ticket_seats', 4);
        update_post_meta($id, '_wps_ticket_urgent', true);
        update_post_meta($id, '_wps_ticket_cover', $cover);

        $this->assertSame('high', WP_Editor_Field::get($id, '_wps_ticket_priority'));
        $this->assertSame('RMA-7', WP_Editor_Field::get(get_post($id), '_wps_ticket_reference'));
        $this->assertSame(4, WP_Editor_Field::get($id, '_wps_ticket_seats'));
        $this->assertTrue(WP_Editor_Field::get($id, '_wps_ticket_urgent'));
        $this->assertSame($cover, WP_Editor_Field::get($id, '_wps_ticket_cover'));
    }

    public function testGetReadsAnUnsetFieldAsItsTypesEmptyValue(): void
    {
        $id = $this->draft();

        $this->assertSame('', WP_Editor_Field::get($id, '_wps_ticket_priority'));
        $this->assertSame('', WP_Editor_Field::get($id, '_wps_ticket_reference'));
        $this->assertSame(0, WP_Editor_Field::get($id, '_wps_ticket_seats'));
        $this->assertFalse(WP_Editor_Field::get($id, '_wps_ticket_urgent'));
        $this->assertSame(0, WP_Editor_Field::get($id, '_wps_ticket_cover'));
        $this->assertNull(WP_Editor_Field::get($id, 'wps_section'));
    }

    public function testGetReadsAValueTheFieldWouldNoLongerStoreAsEmpty(): void
    {
        global $wpdb;
        $id    = $this->draft();
        $cover = $this->attachment();
        update_post_meta($id, '_wps_ticket_cover', $cover);
        // Stored before the option was dropped: written past the sanitizer, as an older declaration would have.
        $wpdb->insert($wpdb->postmeta, ['post_id' => $id, 'meta_key' => '_wps_ticket_priority', 'meta_value' => 'urgent']);
        wp_cache_delete($id, 'post_meta');
        wp_delete_attachment($cover, true);

        $this->assertSame(0, WP_Editor_Field::get($id, '_wps_ticket_cover'));
        $this->assertSame('', WP_Editor_Field::get($id, '_wps_ticket_priority'));
    }

    public function testGetReadsASingleTermAsTheTerm(): void
    {
        $id = $this->draft();
        wp_set_object_terms($id, [$this->hardware], 'wps_section');

        $term = WP_Editor_Field::get($id, 'wps_section');

        $this->assertInstanceOf(\WP_Term::class, $term);
        $this->assertSame($this->hardware, $term->term_id);
    }

    public function testGetReadsTheLowestTermWhenAPostHoldsTwo(): void
    {
        $id = $this->draft();
        wp_set_object_terms($id, [$this->software, $this->hardware], 'wps_section');

        $this->assertSame(min($this->hardware, $this->software), WP_Editor_Field::get($id, 'wps_section')->term_id);
    }

    public function testGetWithAnUndeclaredKeyReturnsNullAndWarns(): void
    {
        $id    = $this->draft();
        $wrong = [];
        $catch = static function ($function_name) use (&$wrong): void {
            $wrong[] = $function_name;
        };
        add_action('doing_it_wrong_run', $catch);
        add_filter('doing_it_wrong_trigger_error', '__return_false');

        $value = WP_Editor_Field::get($id, '_wps_ticket_typo');

        remove_filter('doing_it_wrong_trigger_error', '__return_false');
        remove_action('doing_it_wrong_run', $catch);
        $this->assertNull($value);
        $this->assertSame([WP_Editor_Field::class . '::get'], $wrong);
    }

    public function testGetForAMissingPostReturnsNull(): void
    {
        $this->assertNull(WP_Editor_Field::get(999999, '_wps_ticket_priority'));
    }

    public function testARestSaveRefusedAfterOurCheckDoesNotExemptTheNextClassicSave(): void
    {
        $id      = $this->draft();
        $other   = $this->draft();
        $refuser = static fn () => new \WP_Error('another_plugin', 'Refused by another plugin.', ['status' => 400]);
        add_filter('rest_pre_insert_wps_ticket', $refuser, 20);
        $response = $this->save($id, [
            'status'      => 'publish',
            'wps_section' => [$this->hardware],
            'meta'        => ['_wps_ticket_priority' => 'high'],
        ]);
        remove_filter('rest_pre_insert_wps_ticket', $refuser, 20);
        $this->assertSame('another_plugin', $response->get_data()['code']);

        wp_update_post(['ID' => $other, 'post_status' => 'publish']);

        $this->assertSame('draft', get_post_status($other));
    }
}
