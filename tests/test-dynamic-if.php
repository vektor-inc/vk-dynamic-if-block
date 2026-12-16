<?php
/**
 * Class SampleTest
 *
 * @package vektor-inc/vk-dynamic-if-block
 */

/**
 * Sample test case.
 */

class VkDynamicIfBlockRenderTest extends WP_UnitTestCase
{

    /**
     * Distinguish query targets and delimited IDs. / クエリ対象とIDの境界を区別する。
     */
    public function test_vk_dynamic_if_block_get_cache_key()
    {
        global $wp_query, $post;
        $original_query = $wp_query;
        $original_post = $post;
        $test_cases = array(
            array(
                'test_condition_name' => 'ID 1 と 23',
                'post_id' => 1,
                'object_id' => 23,
                'object' => new WP_Post((object) array('ID' => 23, 'filter' => 'raw')),
            ),
            array(
                'test_condition_name' => 'ID 12 と 3',
                'post_id' => 12,
                'object_id' => 3,
                'object' => new WP_Post((object) array('ID' => 3, 'filter' => 'raw')),
            ),
            array(
                'test_condition_name' => '同じ数値の投稿ID',
                'post_id' => 0,
                'object_id' => 23,
                'object' => new WP_Post((object) array('ID' => 23, 'filter' => 'raw')),
            ),
            array(
                'test_condition_name' => '同じ数値の用語ID',
                'post_id' => 0,
                'object_id' => 23,
                'object' => new WP_Term((object) array('term_id' => 23, 'taxonomy' => 'category')),
            ),
            array(
                'test_condition_name' => '同じ数値のユーザーID',
                'post_id' => 0,
                'object_id' => 23,
                'object' => new WP_User((object) array('ID' => 23)),
            ),
        );
        $keys = array();
        try {
            foreach ($test_cases as $case) {
                // Isolate the ID and object type components. / IDと対象種別の部分を独立して検証する。
                $wp_query = new WP_Query();
                $wp_query->queried_object_id = $case['object_id'];
                $wp_query->queried_object = $case['object'];
                $post = $case['post_id'] ? new WP_Post((object) array('ID' => $case['post_id'], 'filter' => 'raw')) : null;
                $this->assertSame($case['post_id'] ?: false, get_the_ID(), $case['test_condition_name'] . 'の投稿ID');
                $this->assertSame($case['object_id'], get_queried_object_id(), $case['test_condition_name'] . 'の対象ID');
                $key = vk_dynamic_if_block_get_cache_key(array(), 'content', 'vk_dynamic_if_block_');
                $this->assertNotContains($key, $keys, $case['test_condition_name']);
                $this->assertSame($key, vk_dynamic_if_block_get_cache_key(array(), 'content', 'vk_dynamic_if_block_'));
                $keys[] = $key;
            }
        } finally {
            $wp_query = $original_query;
            $post = $original_post;
        }
    }

    /**
     * Supply both stored attribute formats. / 新旧の保存形式を用意する。
     *
     * @return array Render functions and key prefixes. / レンダー関数とキー接頭辞。
     */
    public static function provide_cache_renderers()
    {
        return array(
            '現行構造' => array('vk_dynamic_if_block_render_conditions', 'vk_dynamic_if_block_'),
            '旧構造' => array('vk_dynamic_if_block_render_old_attributes', 'vk_dynamic_if_block_old_'),
        );
    }

    /**
     * Keep cached judgements isolated across pages. / ページ間で表示判定が混ざらないことを確認する。
     *
     * @dataProvider provide_cache_renderers
     */
    public function test_vk_dynamic_if_block_render_conditions_page_cache($renderer, $prefix)
    {
        register_post_type('cache_news', array('public' => true, 'has_archive' => true));
        register_post_type('cache_books', array('public' => true, 'has_archive' => true));
        $post_id = self::factory()->post->create(array('post_title' => 'Cache regression post', 'post_date' => '2001-02-03 12:00:00'));
        $original_post = $GLOBALS['post'] ?? null;
        $page_id = self::factory()->post->create(array('post_type' => 'page'));
        $content = '<p>main</p><div class="vk-dynamic-if-else-block__content">else</div>';
        $main_output = '<p>main</p>';
        $else_output = '<div class="vk-dynamic-if-else-block__content">else</div>';
        $test_cases = array(
            array(
                'test_condition_name' => '検索結果から404へ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_search'),
                'urls' => array('/?s=cache-missing', '/?p=99999999'),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '404から投稿タイプアーカイブへ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_404'),
                'urls' => array('/?p=99999999', '/?post_type=cache_news'),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '投稿タイプアーカイブから検索結果へ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_post_type_archive'),
                'urls' => array('/?post_type=cache_news', '/?s=cache-missing'),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '別の投稿タイプアーカイブへ',
                'type' => 'postType',
                'values' => array('ifPostType' => 'cache_news'),
                'urls' => array('/?post_type=cache_news', '/?post_type=cache_books'),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '年別から月別アーカイブへ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_year'),
                'urls' => array('/?year=2001', '/?year=2001&monthnum=2'),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '最新投稿ホームから404へ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_front_page'),
                'urls' => array('/', '/?p=99999999'),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '通常投稿から固定ページへ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_single'),
                'urls' => array('/?p=' . $post_id, '/?page_id=' . $page_id),
                'expected' => array($main_output, $else_output),
            ),
            array(
                'test_condition_name' => '固定ページから通常投稿へ',
                'type' => 'pageType',
                'values' => array('ifPageType' => 'is_page'),
                'urls' => array('/?page_id=' . $page_id, '/?p=' . $post_id),
                'expected' => array($main_output, $else_output),
            ),
        );
        $actual = array();
        $expected = array();
        try {
            foreach ($test_cases as $case) {
                $attributes = array('exclusion' => false);
                if ('vk_dynamic_if_block_render_conditions' === $renderer) {
                    $attributes['conditions'] = array(array('type' => $case['type'], 'values' => $case['values']));
                } else {
                    $attributes = array_merge($attributes, $case['values']);
                }
                $keys = array();
                $cache_entries = array();
                // go_to() flushes caches; restore real render results to simulate persistent caching.
                // go_to() が消すキャッシュを実際の描画結果から復元し、永続キャッシュを再現する。
                foreach ($case['urls'] as $index => $url) {
                    $this->go_to(home_url($url));
                    foreach ($cache_entries as $stored_key => $stored_result) {
                        wp_cache_set($stored_key, $stored_result, 'vk_dynamic_if_block', 60);
                    }
                    if (!is_singular()) {
                        // A shared header can render before any loop post is set. / ループ前の共通ヘッダーを再現する。
                        $GLOBALS['post'] = null;
                    }
                    $key = vk_dynamic_if_block_get_cache_key($attributes, $content, $prefix);
                    if (0 === $index) {
                        wp_cache_delete($key, 'vk_dynamic_if_block');
                    }
                    $keys[] = $key;
                    $actual[$case['test_condition_name']][] = $renderer($attributes, $content);
                    $cache_entries[$key] = wp_cache_get($key, 'vk_dynamic_if_block');
                    $actual[$case['test_condition_name'] . 'のキャッシュ値'][] = $cache_entries[$key];
                    $actual[$case['test_condition_name'] . 'の再描画'][] = $renderer($attributes, $content);
                }
                $expected[$case['test_condition_name']] = $case['expected'];
                $expected[$case['test_condition_name'] . 'のキャッシュ値'] = array('true', 'false');
                $expected[$case['test_condition_name'] . 'の再描画'] = $case['expected'];
                foreach ($keys as $key) {
                    wp_cache_delete($key, 'vk_dynamic_if_block');
                }
            }
            $this->assertSame($expected, $actual);
        } finally {
            unregister_post_type('cache_news');
            unregister_post_type('cache_books');
            $GLOBALS['post'] = $original_post;
        }
    }

    /**
     * Check that the "days since public" condition does not depend on the site timezone.
     * 公開からの日数条件がサイトのタイムゾーンに左右されないことを確認します。
     */
    public function test_days_since_public_uses_utc_across_site_timezones()
    {
        $original_timezone_string = get_option('timezone_string');
        $original_gmt_offset      = get_option('gmt_offset');
        $days                     = 5;
        $now                      = time();
        // Create posts one hour before and after the expiry time.
        // 期限の1時間前と1時間後になる投稿を作成する。
        $near_expiry_post_id      = wp_insert_post(array(
            'post_status'   => 'publish',
            'post_title'    => 'Days since public near expiry',
            'post_date'     => gmdate('Y-m-d H:i:s', $now - ($days * DAY_IN_SECONDS) + HOUR_IN_SECONDS),
            'post_date_gmt' => gmdate('Y-m-d H:i:s', $now - ($days * DAY_IN_SECONDS) + HOUR_IN_SECONDS),
        ));
        $past_expiry_post_id     = wp_insert_post(array(
            'post_status'   => 'publish',
            'post_title'    => 'Days since public past expiry',
            'post_date'     => gmdate('Y-m-d H:i:s', $now - ($days * DAY_IN_SECONDS) - HOUR_IN_SECONDS),
            'post_date_gmt' => gmdate('Y-m-d H:i:s', $now - ($days * DAY_IN_SECONDS) - HOUR_IN_SECONDS),
        ));

        $timezone_cases = array(
            array('UTC', 'UTC'),
            array('日本時間', 'Asia/Tokyo'),
            array('UTC−のタイムゾーン', 'America/New_York'),
        );
        $actual_results = array();

        // Check both methods across each site timezone.
        // サイトのタイムゾーンごとに2つの指定方法を判定する。
        try {
            foreach ($timezone_cases as $timezone_case) {
                list($timezone_name, $timezone) = $timezone_case;
                update_option('timezone_string', $timezone);

                foreach (array('direct', 'referCustomField') as $method) {
                    $refer_field = 'days_since_public_' . $method;
                    update_post_meta($near_expiry_post_id, $refer_field, (string) $days);
                    update_post_meta($past_expiry_post_id, $refer_field, (string) $days);

                    $this->go_to(get_permalink($near_expiry_post_id));
                    $value = 'direct' === $method ? (string) $days : '';
                    $actual_results[$timezone_name][$method]['期限1時間前は表示'] =
                        vk_dynamic_if_block_check_days_since_public($method, $value, $refer_field);

                    $this->go_to(get_permalink($past_expiry_post_id));
                    $actual_results[$timezone_name][$method]['期限1時間後は非表示'] =
                        ! vk_dynamic_if_block_check_days_since_public($method, $value, $refer_field);
                }
            }
        } finally {
            // Restore the settings and delete the test posts.
            // 設定を戻し、テスト用投稿を削除する。
            update_option('timezone_string', $original_timezone_string);
            update_option('gmt_offset', $original_gmt_offset);
            wp_delete_post($near_expiry_post_id, true);
            wp_delete_post($past_expiry_post_id, true);
        }

        // Build the expected results and compare them with the actual results.
        // 期待値を組み立て、実際の結果と比較する。
        $expected_results = array();
        foreach ($timezone_cases as $timezone_case) {
            list($timezone_name) = $timezone_case;
            foreach (array('direct', 'referCustomField') as $method) {
                $expected_results[$timezone_name][$method] = array(
                    '期限1時間前は表示' => true,
                    '期限1時間後は非表示' => true,
                );
            }
        }
        $this->assertSame($expected_results, $actual_results, '公開からの日数条件は全タイムゾーンでUTC基準で判定');
    }

    /**
     * テストで利用するユーザーの配列
     *
     * @var array
     */
    protected static $test_users = [];

    /**
     * テストで利用する投稿やタクソノミーなどの配列
     *
     * @var array
     */
    protected static $test_posts = [];

    /**
     * クラス全体のセットアップ
     *
     * @param WP_UnitTest_Factory $factory
     */
    public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory )
    {
        self::$test_users = self::create_test_users();
        self::$test_posts = self::create_test_posts();
    }

    /**
     * PHP Unit テストにあたって、ユーザーを登録します。
     *
     * @return array $test_users : 作成したユーザーidを配列で返します。
     */
    public static function create_test_users()
    {

        $test_users = array();

        // テスト用ユーザーを発行.
        $userdata                = array(
        'user_login'   => 'vektor',
        'user_url'     => 'https://vektor-inc.co.jp',
        'user_pass'    => 'password',
        'display_name' => 'Vektor, Inc.',
        );
        $user = get_user_by('login', $userdata['user_login']);
        if ($user ) {
            $test_users['test_user_01'] = $user->ID;
        } else {
            $test_users['test_user_01'] = wp_insert_user($userdata, $userdata['user_pass']);
        }

        // テスト用ユーザーを発行.
        $userdata                = array(
        'user_login'   => 'kurudrive',
        'user_url'     => 'https://vektor-inc.co.jp',
        'user_pass'    => 'password',
        'display_name' => 'Kuru Drive',
        );
        $user = get_user_by('login', $userdata['user_login']);
        if ($user ) {
            $test_users['test_user_02'] = $user->ID;
        } else {
            $test_users['test_user_02'] = wp_insert_user($userdata, $userdata['user_pass']);
        }

        // テスト用エディターユーザーを発行.
        $userdata                = array(
        'user_login'   => 'editor',
        'user_url'     => 'https://vektor-inc.co.jp',
        'user_pass'    => 'password',
        'display_name' => 'Editor User',
        'role'         => 'editor',
        );
        $user = get_user_by('login', $userdata['user_login']);
        if ($user ) {
            $test_users['editor_user'] = $user->ID;
        } else {
            $test_users['editor_user'] = wp_insert_user($userdata, $userdata['user_pass']);
        }

        // テスト用サブスクライバーユーザーを発行.
        $userdata                = array(
        'user_login'   => 'subscriber',
        'user_url'     => 'https://vektor-inc.co.jp',
        'user_pass'    => 'password',
        'display_name' => 'Subscriber User',
        'role'         => 'subscriber',
        );
        $user = get_user_by('login', $userdata['user_login']);
        if ($user ) {
            $test_users['subscriber_user'] = $user->ID;
        } else {
            $test_users['subscriber_user'] = wp_insert_user($userdata, $userdata['user_pass']);
        }

        return $test_users;
    }

    /**
     * PHP Unit テストにあたって、各種投稿やカスタム投稿タイプ、カテゴリーを登録します。
     *
     * @return array $test_posts : 作成した投稿の記事idなどを配列で返します。
     */
    public static function create_test_posts()
    {

        $test_posts = array();
        $test_users = self::$test_users;

        /******************************************
         * カテゴリーの登録 
*/

        // 親カテゴリー parent_category を登録.
        $catarr                           = array(
        'cat_name' => 'parent_category',
        );
        $test_posts['parent_category_id'] = wp_insert_category($catarr);

        // 子カテゴリー child_category を登録.
        $catarr                          = array(
        'cat_name'        => 'child_category',
        'category_parent' => $test_posts['parent_category_id'],
        );
        $test_posts['child_category_id'] = wp_insert_category($catarr);

        // 投稿を割り当てないカテゴリー no_post_category を登録.
        $catarr                            = array(
        'cat_name' => 'no_post_category',
        );
        $test_posts['no_post_category_id'] = wp_insert_category($catarr);

        /******************************************
         * タグの登録 
*/
        $args                      = array(
        'slug' => 'test_tag_name',
        );
        $term_info                 = wp_insert_term('test_tag_name', 'post_tag', $args);
        $test_posts['test_tag_id'] = $term_info['term_id'];

        /******************************************
         * 投稿タイプ event を追加 
*/
        register_post_type(
            'event',
            array(
            'label'       => 'Event',
            'has_archive' => true,
            'public'      => true,
            )
        );

        /******************************************
         * カスタム分類 event_cat を追加 
*/
        register_taxonomy(
            'event_cat',
            'event',
            array(
            'label'        => 'Event Category',
            'rewrite'      => array( 'slug' => 'event_cat' ),
            'hierarchical' => true,
            )
        );

        /******************************************
         * カスタム分類 の登録 
*/
        $args                        = array(
        'slug' => 'event_category_name',
        );
        $term_info                   = wp_insert_term('event_category_name', 'event_cat', $args);
        $test_posts['event_term_id'] = $term_info['term_id'];

        /******************************************
         * ターム条件テスト用のカスタム分類を追加 
*/
        register_taxonomy(
            'test_cat',
            'post',
            array(
            'label'        => 'Test Category',
            'rewrite'      => array( 'slug' => 'test_cat' ),
            'hierarchical' => true,
            )
        );

        register_taxonomy(
            'test_cat2',
            'post',
            array(
            'label'        => 'Test Category 2',
            'rewrite'      => array( 'slug' => 'test_cat2' ),
            'hierarchical' => true,
            )
        );

        /******************************************
         * ターム条件テスト用のタームを登録 
*/
        $args                        = array(
        'slug' => 'test_term_1',
        );
        $term_info                   = wp_insert_term('Test Term 1', 'test_cat', $args);
        $test_posts['test_cat_term_1_id'] = $term_info['term_id'];

        $args                        = array(
        'slug' => 'test_term_2',
        );
        $term_info                   = wp_insert_term('Test Term 2', 'test_cat', $args);
        $test_posts['test_cat_term_2_id'] = $term_info['term_id'];

        $args                        = array(
        'slug' => 'test_cat2_term_1',
        );
        $term_info                   = wp_insert_term('Test Cat2 Term 1', 'test_cat2', $args);
        $test_posts['test_cat2_term_1_id'] = $term_info['term_id'];

        $args                        = array(
        'slug' => 'test_cat2_term_2',
        );
        $term_info                   = wp_insert_term('Test Cat2 Term 2', 'test_cat2', $args);
        $test_posts['test_cat2_term_2_id'] = $term_info['term_id'];

        /******************************************
         * テスト用投稿の登録 
*/

        // 通常の投稿 Test Post を投稿. ( ユーザー: test_user_01 )
        $post                  = array(
        'post_title'    => 'Test Post 01',
        'post_status'   => 'publish',
        'post_author'   => $test_users['test_user_01'],
        'post_content'  => 'content',
        'post_category' => array( $test_posts['parent_category_id'] ),
        );
        $test_posts['post_id'] = wp_insert_post($post);
        // 投稿にカテゴリー指定.
        wp_set_object_terms($test_posts['post_id'], 'child_category', 'category');
        wp_set_object_terms($test_posts['post_id'], 'test_tag_name', 'post_tag');

        // 通常の投稿 Test Post を投稿. ( ユーザー: test_user_02 )
        $post                  = array(
        'post_title'    => 'Test Post 02',
        'post_status'   => 'publish',
        'post_author'   => $test_users['test_user_02'],
        'post_content'  => 'content',
        'post_category' => array( $test_posts['parent_category_id'] ),
        );
        $test_posts['post_id'] = wp_insert_post($post);
        // 投稿にカテゴリー指定.
        wp_set_object_terms($test_posts['post_id'], 'child_category', 'category');
        wp_set_object_terms($test_posts['post_id'], 'test_tag_name', 'post_tag');

        // 固定ページ Parent Page を投稿.
        $post                         = array(
        'post_title'   => 'Parent Page',
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_author'  => $test_users['test_user_01'],
        'post_content' => 'content',
        );
        $test_posts['parent_page_id'] = wp_insert_post($post);

        // 固定ページの子ページ Child Page を投稿.
        $post = array(
        'post_title'   => 'Child Page',
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_author'  => $test_users['test_user_01'],
        'post_content' => 'content',
        'post_parent'  => $test_posts['parent_page_id'],

        );
        $test_posts['child_page_id'] = wp_insert_post($post);

        // Create pages below and outside the selected page for scope checks.
        // 選択ページの配下と別系統を判定するページを用意する。
        $test_posts['scope_parent_page_id'] = wp_insert_post(array(
            'post_title' => 'Scope Parent Page',
            'post_type' => 'page',
            'post_status' => 'publish',
        ));
        $test_posts['scope_child_page_id'] = wp_insert_post(array(
            'post_title' => 'Scope Child Page',
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_parent' => $test_posts['scope_parent_page_id'],
        ));
        $test_posts['scope_grandchild_page_id'] = wp_insert_post(array(
            'post_title' => 'Grandchild Page',
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_parent' => $test_posts['scope_child_page_id'],
        ));
        $test_posts['other_page_id'] = wp_insert_post(array(
            'post_title' => 'Other Page',
            'post_type' => 'page',
            'post_status' => 'publish',
        ));

        // 投稿トップ用の固定ページ Post Top を投稿.
        $post                       = array(
        'post_title'   => 'Post Top',
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_author'  => $test_users['test_user_01'],
        'post_content' => 'content',
        );
        $test_posts['home_page_id'] = wp_insert_post($post);

        // フロントページ用の固定ページ Front Page を投稿.
        $post                        = array(
        'post_title'   => 'Front Page',
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_author'  => $test_users['test_user_01'],
        'post_content' => 'content',
        );
        $test_posts['front_page_id'] = wp_insert_post($post);

        // カスタム投稿タイプ event 用の Event Test Post を投稿.
        $post                        = array(
        'post_title'   => 'Event Test Post',
        'post_type'    => 'event',
        'post_status'  => 'publish',
        'post_author'  => $test_users['test_user_01'],
        'post_content' => 'content',
        'post_date'    => date('Y-m-d', strtotime('-5 days', strtotime(date('Y-m-d')))),
        );
        $test_posts['event_post_id'] = wp_insert_post($post);

        // 作成した Event Test Post にイベントカテゴリーを指定.
        wp_set_object_terms($test_posts['event_post_id'], 'event_category_name', 'event_cat');

        // テスト用投稿にターム条件テスト用のタームを割り当て
        wp_set_object_terms($test_posts['post_id'], 'test_term_1', 'test_cat');
        wp_set_object_terms($test_posts['post_id'], 'test_cat2_term_1', 'test_cat2');

        return $test_posts;
    }

    /**
     * Test render call back ブロックのテスト
     */
    public function test_vk_dynamic_if_block_render()
    {

        print PHP_EOL;
        print '------------------------------------' . PHP_EOL;
        print 'vk_dynamic_if' . PHP_EOL;
        print '------------------------------------' . PHP_EOL;
        print PHP_EOL;

        // Create test posts.
        $test_posts = self::$test_posts;
        $test_users = self::$test_users;

        // User used by the 'is_login' cases. Creating it here guarantees that the user exists,
        // because a missing user id would silently fall back to the logged out state and turn a
        // failing case into a passing one.
        // 'is_login' のケースで使うユーザー。ここで作成して実在を保証する。
        // 存在しないユーザーIDを指定すると未ログイン状態に化けてしまい、
        // 本来失敗するべきケースが誤って成功するため
        $login_user_id = self::factory()->user->create();

        // Pages used by the 'postField' cases. Dedicated pages are created here so that the cases
        // do not depend on the excerpt, the featured image or the post meta left by other cases.
        // The excerpt is passed explicitly because the post factory generates one when omitted.
        // 'postField' のケースで使う固定ページ。他のケースが残す抜粋・アイキャッチ画像・投稿メタに
        // 左右されないよう、専用の固定ページをここで作成する。
        // 投稿のファクトリーは抜粋を省略すると自動で作るため、抜粋は明示的に渡す
        $post_field_posts = array(
            // Excerpt entered. / 抜粋あり
            'excerpt'            => self::factory()->post->create(
                array(
                    'post_type'    => 'page',
                    'post_title'   => 'Post Field Excerpt Page',
                    'post_content' => 'content',
                    'post_excerpt' => 'Manual excerpt',
                )
            ),
            // Content only. Core generates an excerpt from this content, like a sitemap page.
            // 本文のみで抜粋は空。サイトマップのページのように、コアは本文から抜粋を自動生成する
            'content_only'       => self::factory()->post->create(
                array(
                    'post_type'    => 'page',
                    'post_title'   => 'Post Field Content Only Page',
                    'post_content' => 'Home Blog Profile Contact',
                    'post_excerpt' => '',
                )
            ),
            // Excerpt with whitespace only. / 空白だけの抜粋
            'whitespace_excerpt' => self::factory()->post->create(
                array(
                    'post_type'    => 'page',
                    'post_title'   => 'Post Field Whitespace Excerpt Page',
                    'post_content' => 'content',
                    'post_excerpt' => " \n\t ",
                )
            ),
            // Featured image set. / アイキャッチ画像あり
            'featured_image'     => self::factory()->post->create(
                array(
                    'post_type'    => 'page',
                    'post_title'   => 'Post Field Featured Image Page',
                    'post_content' => 'content',
                    'post_excerpt' => '',
                )
            ),
            // Featured image ID pointing to a missing attachment. / 存在しない添付を指すアイキャッチ画像 ID
            'missing_image'      => self::factory()->post->create(
                array(
                    'post_type'    => 'page',
                    'post_title'   => 'Post Field Missing Image Page',
                    'post_content' => 'content',
                    'post_excerpt' => '',
                )
            ),
        );
        $post_field_attachment_id = self::factory()->attachment->create_object(
            array(
                'file'           => 'post-field-test.jpg',
                'post_mime_type' => 'image/jpeg',
                'post_parent'    => $post_field_posts['featured_image'],
            )
        );
        set_post_thumbnail($post_field_posts['featured_image'], $post_field_attachment_id);
        update_post_meta($post_field_posts['missing_image'], '_thumbnail_id', 999999);

        // The whitespace only excerpt must be saved as is, otherwise its case passes without checking trim().
        // 空白だけの抜粋がそのまま保存されていないと、trim() を確かめないままケースが通ってしまうため確認する
        $this->assertSame(" \n\t ", get_post_field('post_excerpt', $post_field_posts['whitespace_excerpt'], 'raw'));

        $tests = array(
        /******************************************
         * Front Page 
*/
        array(
        'name'      => 'Front Page',
        'go_to'     => home_url(),
        'attribute' => array(
        'conditions' => array(
         array(
          'type'   => 'pageType',
          'values' => array( 'ifPageType' => 'is_front_page' ),
         ),
                    ),
        ),
        'content'   => 'Front Page',
        'expected'  => 'Front Page',
        ),
        array(
        'name'      => 'Front Post Home',
        'options'   => array(
                    'show_on_front' => 'posts',
        ),
        'go_to'     => home_url(),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_front_page' ),
                        ),
        ),
        ),
        'content'   => 'Front Post Home',
        'expected'  => 'Front Post Home',
        ),
        array(
        'name'      => 'Front Post If Home',
        'go_to'     => home_url(),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_home' ),
                        ),
        ),
        ),
        'content'   => 'Front Post If Home',
        'expected'  => 'Front Post If Home',
        ),

        array(
        'name'      => 'Front exclusion ( Front-page: page, Posts page: page )',
        'options'   => array(
                    'page_on_front'  => $test_posts['front_page_id'],
                    'show_on_front'  => 'page',
                    'page_for_posts' => $test_posts['home_page_id'],
        ),
        'go_to'     => home_url(),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_front_page' ),
                        ),
        ),
        ),
        'content'   => 'Front excluded',
        'expected'  => '',
        ),
        array(
        'name'      => 'Front exclusion ( Front-page: posts )',
        'options'   => array(
                    'show_on_front' => 'posts',
        ),
        'go_to'     => home_url(),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_front_page' ),
                        ),
        ),
        ),
        'content'   => 'Front excluded',
        'expected'  => '',
        ),

        /******************************************
         * Home 
*/
        array(
        'name'      => 'Home',
        'options'   => array(
                    'page_on_front'  => $test_posts['front_page_id'],
                    'show_on_front'  => 'page',
                    'page_for_posts' => $test_posts['home_page_id'],
        ),
        'go_to'     => get_permalink($test_posts['home_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_home' ),
                        ),
        ),
        ),
        'content'   => 'Home',
        'expected'  => 'Home',
        ),
        /******************************************
         * Archive Page 
*/
        array(
        'name'      => 'Post Type Archive page',
        'go_to'     => get_post_type_archive_link('event'),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_archive' ),
                        ),
        ),
        ),
        'content'   => 'Post Type Archive page',
        'expected'  => 'Post Type Archive page',
        ),
        /******************************************
         * Yearly Archive page 
*/
        array(
        'name'      => 'Yearly Archive page',
        'go_to'     => get_year_link(gmdate('Y')),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_year' ),
                        ),
        ),
        ),
        'content'   => 'Yearly Archive page',
        'expected'  => 'Yearly Archive page',
        ),
        /******************************************
        * Monthly Archive page 
*/
        array(
        'name'      => 'Monthly Archive page',
        'go_to'     => get_month_link(gmdate('Y'), gmdate('m')),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_month' ),
                        ),
        ),
        ),
        'content'   => 'Monthly Archive page',
        'expected'  => 'Monthly Archive page',
        ),
        /******************************************
        * Daily Archive page 
*/
        array(
        'name'      => 'Daily Archive page',
        'go_to'     => get_day_link(gmdate('Y'), gmdate('m'), gmdate('d')),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_date' ),
                        ),
        ),
        ),
        'content'   => 'Daily Archive page',
        'expected'  => 'Daily Archive page',
        ),
        /******************************************
        * Post Type Archive page 
*/
        array(
        'name'      => 'Post Type Archive page',
        'go_to'     => get_post_type_archive_link('event'),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_post_type_archive' ),
                        ),
        ),
        ),
        'content'   => 'Post Type Archive page',
        'expected'  => 'Post Type Archive page',
        ),
        /******************************************
        * Custom Post Type Monthly Archive page (should not show with is_post_type_archive) 
*/
        array(
        'name'      => 'Custom Post Type Monthly Archive page - is_post_type_archive should be false',
        'go_to'     => get_month_link(gmdate('Y'), gmdate('m')) . '?post_type=event',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_post_type_archive' ),
                        ),
        ),
        ),
        'content'   => 'Custom Post Type Monthly Archive page',
        'expected'  => '',
        ),
        /******************************************
        * Custom Post Type Yearly Archive page (should not show with is_post_type_archive) 
*/
        array(
        'name'      => 'Custom Post Type Yearly Archive page - is_post_type_archive should be false',
        'go_to'     => get_year_link(gmdate('Y')) . '?post_type=event',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_post_type_archive' ),
                        ),
        ),
        ),
        'content'   => 'Custom Post Type Yearly Archive page',
        'expected'  => '',
        ),
        /******************************************
        * Custom Post Type Daily Archive page (should not show with is_post_type_archive) 
*/
        array(
        'name'      => 'Custom Post Type Daily Archive page - is_post_type_archive should be false',
        'go_to'     => get_day_link(gmdate('Y'), gmdate('m'), gmdate('d')) . '?post_type=event',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_post_type_archive' ),
                        ),
        ),
        ),
        'content'   => 'Custom Post Type Daily Archive page',
        'expected'  => '',
        ),
        /******************************************
        * Category archive page 
*/
        array(
        'name'      => 'Category archive page',
        'go_to'     => get_category_link($test_posts['parent_category_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_category' ),
                        ),
        ),
        ),
        'content'   => 'Category Archive page',
        'expected'  => 'Category Archive page',
        ),
        array(
        'name'      => 'Category archive page',
        'go_to'     => get_category_link($test_posts['parent_category_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_archive' ),
                        ),
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'post' ),
                        ),
        ),
        ),
        'content'   => 'Category Archive page',
        'expected'  => 'Category Archive page',
        ),
        /******************************************
        * Tag archive page 
*/
        array(
        'name'      => 'Tag archive page',
        'go_to'     => get_term_link($test_posts['test_tag_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_tag' ),
                        ),
        ),
        ),
        'content'   => 'Tag Archive page',
        'expected'  => 'Tag Archive page',
        ),
        /******************************************
        * Term archive page 
*/
        array(
        'name'      => 'Term archive page',
        'go_to'     => get_term_link($test_posts['event_term_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_tax' ),
                        ),
        ),
        ),
        'content'   => 'Term Archive page',
        'expected'  => 'Term Archive page',
        ),
        array(
        'name'      => 'Term archive page',
        'go_to'     => get_term_link($test_posts['event_term_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_archive' ),
                        ),
        ),
        ),
        'content'   => 'Term Archive page',
        'expected'  => 'Term Archive page',
        ),
        /******************************************
        * Page 
*/
        array(
        'name'      => 'Page',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Page',
        'expected'  => 'Page',
        ),
        /******************************************
        * Single 
*/
        array(
        'name'      => 'Single',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
        ),
        ),
        'content'   => 'Single',
        'expected'  => 'Single',
        ),
        array(
        'name'      => 'Single',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                        array(
                            'type'   => 'postAuthor',
                            'values' => array( 'postAuthor' => $test_users['test_user_02'] ),
                        ),
        ),
        ),
        'content'   => 'Single',
        'expected'  => 'Single',
        ),
        /******************************************
        * Post Type Event 
*/
        // Post Type Archive page.
        array(
        'name'      => 'Post Type Archive page',
        'go_to'     => get_post_type_archive_link('event'),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_post_type_archive' ),
                        ),
        ),
        ),
        'content'   => 'Post Type Archive page',
        'expected'  => 'Post Type Archive page',
        ),
        array(
        'name'      => 'Post Type Archive page',
        'go_to'     => get_post_type_archive_link('event'),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'event' ),
                        ),
        ),
        ),
        'content'   => 'Post Type Archive page',
        'expected'  => 'Post Type Archive page',
        ),
        // Term archive page.
        array(
        'name'      => 'Term archive page',
        'go_to'     => get_term_link($test_posts['event_term_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'event' ),
                        ),
        ),
        ),
        'content'   => 'Term Archive page',
        'expected'  => 'Term Archive page',
        ),
        array(
        'name'      => 'Term archive page',
        'go_to'     => get_term_link($test_posts['event_term_id']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'event' ),
                        ),
        ),
        ),
        'content'   => 'Term Archive page',
        'expected'  => 'Term Archive page',
        ),
        // Author archive page.
        array(
        'name'      => 'Author archive page',
        'go_to'     => get_author_posts_url($test_users['test_user_01']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_author' ),
                        ),
        ),
        ),
        'content'   => 'Author Archive page',
        'expected'  => 'Author Archive page',
        ),
        array(
        'name'      => 'Author archive page',
        'go_to'     => get_author_posts_url($test_users['test_user_01']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_author' ),
                        ),
                        array(
                            'type'   => 'postAuthor',
                            'values' => array( 'postAuthor' => $test_users['test_user_01'] ),
                        ),
        ),
        ),
        'content'   => 'Author Archive page',
        'expected'  => 'Author Archive page',
        ),
        array(
        'name'      => 'Author archive page',
        'go_to'     => get_author_posts_url($test_users['test_user_01']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_author' ),
                        ),
                        array(
                            'type'   => 'postAuthor',
                            'values' => array( 'postAuthor' => $test_users['test_user_02'] ),
                        ),
        ),
        ),
        'content'   => 'Author archive page',
        'expected'  => '',
        ),
        // single.
        array(
        'name'      => 'Post Type Event',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'event' ),
                        ),
        ),
        ),
        'content'   => 'Post Type Event',
        'expected'  => 'Post Type Event',
        ),
        // single exclusion.
        array(
        'name'      => '! Post Type Event',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'event' ),
                        ),
        ),
        ),
        'content'   => 'Post Type Event',
        'expected'  => '',
        ),
        /******************************************
        * 404 Page 
*/
        // URLで home_url() . /non-exist-page/ にアクセスしてもサーバー側で Not Found にされてしまい WordPressの 404 にならないため
        // home_url() . '/?cat=999999' で指定している
        array(
        'name'      => '404 Page',
        'go_to'     => home_url() . '/?cat=999999',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_404' ),
                        ),
        ),
        ),
        'content'   => '404 Page',
        'expected'  => '404 Page',
        ),
        /******************************************
         * カスタムフィールド
         *
         * @since 0.4.0 
*/

        array(
        'name'      => 'Custom Field Exist',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => 'valueExists',
                                'customFieldValue' => '',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => '100',
        ),
        'content'   => 'Custom Field Exist',
        'expected'  => 'Custom Field Exist',
        ),
        array(
        'name'      => 'Custom Field no value',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => 'valueExists',
                                'customFieldValue' => '',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => '',
        ),
        'content'   => 'Custom Field Exist',
        'expected'  => '',
        ),
        array(
        'name'      => 'Custom Field value exist string 0',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => 'valueExists',
                                'customFieldValue' => '',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => '0',
        ),
        'content'   => '0',
        'expected'  => '0',
        ),
        array(
        'name'      => 'Custom Field value exist number 0',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => 'valueExists',
                                'customFieldValue' => '',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => 0,
        ),
        'content'   => '0',
        'expected'  => '0',
        ),
        array(
        'name'      => 'Custom Field value match',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => 'valueEquals',
                                'customFieldValue' => '100',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => '100',
        ),
        'content'   => 'Custom Field value match',
        'expected'  => 'Custom Field value match',
        ),
        array(
        'name'      => 'Custom Field value not match',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => 'valueEquals',
                                'customFieldValue' => '100',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => '',
        ),
        'content'   => 'Custom Field value not match',
        'expected'  => '',
        ),
        array(
        'name'      => 'Custom Field value not match',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'customField',
                            'values' => array(
                                'customFieldName'  => 'price',
                                'customFieldRule'  => null,
                                'customFieldValue' => '100',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'price',
                    'meta_value' => '100',
        ),
        'content'   => 'customFieldRule not set',
        'expected'  => 'customFieldRule not set',
        ),
        /******************************************
         * Post Field / 投稿の項目
         *
         * The content differs per case so that no case hits the cached result of another case.
         * 他のケースのキャッシュ結果に当たらないよう、ケースごとに中身の文言を変えている
*/
        // Excerpt / 抜粋
        array(
        'name'      => 'Post Field excerpt is set / excerpt entered',
        'go_to'     => get_permalink($post_field_posts['excerpt']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set / excerpt entered',
        'expected'  => 'Post Field excerpt is set / excerpt entered',
        ),
        // The page has content but no excerpt, so core displays an excerpt generated from the content.
        // The block must not be displayed in this case.
        // 本文はあるが抜粋は空のため、コアは本文から自動生成した抜粋を表示する。このときブロックは表示しない
        array(
        'name'      => 'Post Field excerpt is set / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set / content only and empty excerpt',
        'expected'  => '',
        ),
        array(
        'name'      => 'Post Field excerpt is set / whitespace only excerpt',
        'go_to'     => get_permalink($post_field_posts['whitespace_excerpt']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set / whitespace only excerpt',
        'expected'  => '',
        ),
        // A saved postFieldRule is ignored, so the condition stays "is set".
        // 保存済みの postFieldRule は無視し、判定は「設定されている」のままにする
        array(
        'name'      => 'Post Field excerpt with saved postFieldRule isNotSet / excerpt entered',
        'go_to'     => get_permalink($post_field_posts['excerpt']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField'     => 'excerpt',
                                'postFieldRule' => 'isNotSet',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt with saved postFieldRule isNotSet / excerpt entered',
        'expected'  => 'Post Field excerpt with saved postFieldRule isNotSet / excerpt entered',
        ),
        // 'none', empty and unknown fields mean "no restriction".
        // 'none'・空・未知の項目は「条件なし」として扱う
        array(
        'name'      => 'Post Field none / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'none',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field none / content only and empty excerpt',
        'expected'  => 'Post Field none / content only and empty excerpt',
        ),
        array(
        'name'      => 'Post Field empty / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => '',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field empty / content only and empty excerpt',
        'expected'  => 'Post Field empty / content only and empty excerpt',
        ),
        array(
        'name'      => 'Post Field unknown field / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'unknownField',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field unknown field / content only and empty excerpt',
        'expected'  => 'Post Field unknown field / content only and empty excerpt',
        ),
        // Exclusion and Else block. / 除外指定と Else ブロック
        array(
        'name'      => 'Post Field excerpt is set with exclusion / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set with exclusion / content only and empty excerpt',
        'expected'  => 'Post Field excerpt is set with exclusion / content only and empty excerpt',
        ),
        array(
        'name'      => 'Post Field excerpt is set with else block / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt else block main<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Post Field excerpt else block content</div></div>',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Post Field excerpt else block content</div></div>',
        ),
        // Featured image / アイキャッチ画像
        array(
        'name'      => 'Post Field featured image is set / featured image set',
        'go_to'     => get_permalink($post_field_posts['featured_image']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'featuredImage',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field featured image is set / featured image set',
        'expected'  => 'Post Field featured image is set / featured image set',
        ),
        array(
        'name'      => 'Post Field featured image is set / no featured image',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'featuredImage',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field featured image is set / no featured image',
        'expected'  => '',
        ),
        array(
        'name'      => 'Post Field featured image is set / featured image ID of a missing attachment',
        'go_to'     => get_permalink($post_field_posts['missing_image']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'featuredImage',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field featured image is set / featured image ID of a missing attachment',
        'expected'  => '',
        ),
        // Pages without a current post are treated as "not set".
        // 表示中の投稿が無いページは「設定されていない」として扱う
        array(
        'name'      => 'Post Field excerpt is set / 404 page',
        'go_to'     => home_url() . '/?cat=999999',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set / 404 page',
        'expected'  => '',
        ),
        array(
        'name'      => 'Post Field featured image is set / search results with no hits',
        'go_to'     => home_url() . '/?s=post-field-no-such-keyword',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'featuredImage',
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field featured image is set / search results with no hits',
        'expected'  => '',
        ),
        // Condition list saved by the editor (a group holding the conditions).
        // エディタが保存する形の条件（条件を持つグループ）
        array(
        'name'      => 'Post Field excerpt is set in a condition group / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'postField',
                                    'values' => array(
                                        'postField' => 'excerpt',
                                    ),
                                ),
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set in a condition group / content only and empty excerpt',
        'expected'  => '',
        ),
        // The 'groups' attribute. / 'groups' 属性
        array(
        'name'      => 'Post Field excerpt is set in groups / excerpt entered',
        'go_to'     => get_permalink($post_field_posts['excerpt']),
        'attribute' => array(
                    'groups' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'postField',
                                    'values' => array(
                                        'postField' => 'excerpt',
                                    ),
                                ),
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set in groups / excerpt entered',
        'expected'  => 'Post Field excerpt is set in groups / excerpt entered',
        ),
        array(
        'name'      => 'Post Field excerpt is set in groups / content only and empty excerpt',
        'go_to'     => get_permalink($post_field_posts['content_only']),
        'attribute' => array(
                    'groups' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'postField',
                                    'values' => array(
                                        'postField' => 'excerpt',
                                    ),
                                ),
                            ),
                        ),
        ),
        ),
        'content'   => 'Post Field excerpt is set in groups / content only and empty excerpt',
        'expected'  => '',
        ),
        /******************************************
        * User Role
*/
        array(
        'name'      => 'Page viewable by administrator and editor',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'userRole',
                            'values' => array( 'userRole' => array( 'administrator', 'editor' ) ),
                        ),
        ),
        ),
        'content'   => 'Page viewable by administrator and editor',
        'expected'  => '',
        ),
        array(
        'name'      => 'No restrictions on viewers',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'userRole',
                            'values' => array( 'userRole' => array() ),
                        ),
        ),
        ),
        'content'   => 'No restrictions on viewers',
        'expected'  => 'No restrictions on viewers',
        ),
        array(
        'name'      => 'Editor can view',
        'go_to'     => home_url(),
        'user'      => 'editor',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'userRole',
                            'values' => array( 'userRole' => array( 'editor' ) ),
                        ),
        ),
        ),
        'content'   => 'Editor can view',
        'expected'  => 'Editor can view',
        ),
        array(
        'name'      => 'Subscriber can not view',
        'go_to'     => home_url(),
        'user'      => 'subscriber',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'userRole',
                            'values' => array( 'userRole' => array( 'editor' ) ),
                        ),
        ),
        ),
        'content'   => 'Subscriber can not view',
        'expected'  => '',
        ),
        array(
        'name'      => 'Not log-in user can not view',
        'go_to'     => home_url(),
        'user'      => 'not-log-in',
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'userRole',
                            'values' => array( 'userRole' => array( 'editor' ) ),
                        ),
        ),
        ),
        'content'   => 'Not log-in user can not view',
        'expected'  => '',
        ),
        /******************************************
        * Login User Only 
*/
        array(
        'name'      => 'Only login user can view',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'loginUser',
                            'values' => array( 'showOnlyLoginUser' => true ),
                        ),
        ),
        ),
        'is_login'  => true,
        'content'   => 'Only login user can view',
        'expected'  => 'Only login user can view',
        ),
        array(
        'name'      => 'Only login user can view',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'loginUser',
                            'values' => array( 'showOnlyLoginUser' => true ),
                        ),
        ),
        ),
        'is_login'  => false,
        'content'   => 'Only login user can view',
        'expected'  => '',
        ),
        /******************************************
        * Mobile Device 
*/
        array(
        'name'      => 'Only mobile devices can view (mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => true ),
                        ),
        ),
        ),
        'is_mobile' => true,
        'content'   => 'Only mobile devices can view (mobile)',
        'expected'  => 'Only mobile devices can view (mobile)',
        ),
        array(
        'name'      => 'Only mobile devices can view (non-mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => true ),
                        ),
        ),
        ),
        'is_mobile' => false,
        'content'   => 'Only mobile devices can view (non-mobile)',
        'expected'  => '',
        ),
        array(
        'name'      => 'Mobile device not specified (mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => false ),
                        ),
        ),
        ),
        'is_mobile' => true,
        'content'   => 'Mobile device not specified (mobile)',
        'expected'  => 'Mobile device not specified (mobile)',
        ),
        array(
        'name'      => 'Mobile device not specified (non-mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => false ),
                        ),
        ),
        ),
        'is_mobile' => false,
        'content'   => 'Mobile device not specified (non-mobile)',
        'expected'  => 'Mobile device not specified (non-mobile)',
        ),
        // issue #115: New three-value tests following the change of the "Device Type" condition type to a SelectControl.
        // issue #115: 条件タイプ「デバイスの種類」を SelectControl 化したことに伴う新しい3値のテスト
        // "No restriction" ('none'): always displayed.
        // 「指定なし」（'none'）: 常に表示される
        array(
        'name'      => 'Device type "No restriction" (mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'none' ),
                        ),
        ),
        ),
        'is_mobile' => true,
        'content'   => 'Device type "No restriction" (mobile)',
        'expected'  => 'Device type "No restriction" (mobile)',
        ),
        array(
        'name'      => 'Device type "No restriction" (non-mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'none' ),
                        ),
        ),
        ),
        'is_mobile' => false,
        'content'   => 'Device type "No restriction" (non-mobile)',
        'expected'  => 'Device type "No restriction" (non-mobile)',
        ),
        // "Mobile Devices Only" ('mobileOnly'): displayed only on mobile devices.
        // 「モバイル端末のみ表示」（'mobileOnly'）: モバイル端末でのみ表示される
        array(
        'name'      => 'Device type "Mobile Devices Only" (mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'mobileOnly' ),
                        ),
        ),
        ),
        'is_mobile' => true,
        'content'   => 'Device type "Mobile Devices Only" (mobile)',
        'expected'  => 'Device type "Mobile Devices Only" (mobile)',
        ),
        array(
        'name'      => 'Device type "Mobile Devices Only" (non-mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'mobileOnly' ),
                        ),
        ),
        ),
        'is_mobile' => false,
        'content'   => 'Device type "Mobile Devices Only" (non-mobile)',
        'expected'  => '',
        ),
        // "PC Only" ('pcOnly'): displayed only on non-mobile devices (PC). This is the newly added option.
        // 「PC表示のみ」（'pcOnly'）: モバイル端末以外（PC）でのみ表示される。今回新規追加の選択肢
        array(
        'name'      => 'Device type "PC Only" (mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'pcOnly' ),
                        ),
        ),
        ),
        'is_mobile' => true,
        'content'   => 'Device type "PC Only" (mobile)',
        'expected'  => '',
        ),
        array(
        'name'      => 'Device type "PC Only" (non-mobile)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'pcOnly' ),
                        ),
        ),
        ),
        'is_mobile' => false,
        'content'   => 'Device type "PC Only" (non-mobile)',
        'expected'  => 'Device type "PC Only" (non-mobile)',
        ),
        /******************************************
         * Display Period 
*/
        // not specified
        array(
        'name'      => 'Display Period not specified',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'none',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => '',
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period not specified',
        'expected'  => 'Display Period not specified',
        ),
        // deadline
        array(
        'name'      => 'Display Period [ deadline / direct / after today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d H:i', strtotime('+5 days')),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ deadline / direct / after today]( true )',
        'expected'  => 'Display Period [ deadline / direct / after today]( true )',
        ),
        array(
        'name'      => 'Display Period [ deadline / direct / before today]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d H:i', strtotime('-5 days')),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ deadline / direct / before today]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ deadline / direct / before now]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d H:i', strtotime('-1 hours')),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ deadline / direct / before now]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ deadline / direct / Y-m-d today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d'),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ deadline / direct / Y-m-d today]( true )',
        'expected'  => 'Display Period [ deadline / direct / Y-m-d today]( true )',
        ),
        array(
        'name'      => 'Display Period [ deadline / referCustomField / after today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'datetime',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'datetime',
                    'meta_value' => date('Y-m-d H:i', strtotime('+5 days')),
        ),
        'content'   => 'Display Period [ deadline / referCustomField / after today]( true )',
        'expected'  => 'Display Period [ deadline / referCustomField / after today]( true )',
        ),
        array(
        'name'      => 'Display Period [ deadline / referCustomField / before today]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'datetime',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'datetime',
                    'meta_value' => date('Y-m-d H:i', strtotime('-5 days')),
        ),
        'content'   => 'Display Period [ deadline / referCustomField / before today]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ deadline / referCustomField(Y-m-d H:i:s) / before today]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'datetime',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'datetime',
                    'meta_value' => date('Y-m-d H:i:s', strtotime('-5 days')),
        ),
        'content'   => 'Display Period [ deadline / referCustomField(Y-m-d H:i:s) / before today]( false )',
        'expected'  => '',
        ),
        // startline /////////////////////////////////////////////////////////////////////.
        array(
        'name'      => 'Display Period [ startline / direct / after today]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d H:i', strtotime('+5 days')),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ startline / direct / after today]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ startline / direct / before today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d H:i', strtotime('-5 days')),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ startline / direct / before today]( true )',
        'expected'  => 'Display Period [ startline / direct / before today]( true )',
        ),
        array(
        'name'      => 'Display Period [ startline / direct / before now]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d H:i', strtotime('-1 hours')),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ startline / direct / before now]( true )',
        'expected'  => 'Display Period [ startline / direct / before now]( true )',
        ),
        array(
        'name'      => 'Display Period [ startline / direct / Y-m-d today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => date('Y-m-d'),
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ startline / direct / Y-m-d today]( true )',
        'expected'  => 'Display Period [ startline / direct / Y-m-d today]( true )',
        ),
        array(
        'name'      => 'Display Period [ startline / referCustomField / after today]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'datetime',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'datetime',
                    'meta_value' => date('Y-m-d H:i', strtotime('+5 days')),
        ),
        'content'   => 'Display Period [ startline / referCustomField / after today]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ startline / referCustomField / before today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'datetime',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'datetime',
                    'meta_value' => date('Y-m-d H:i', strtotime('-5 days')),
        ),
        'content'   => 'Display Period [ startline / referCustomField / before today]( true )',
        'expected'  => 'Display Period [ startline / referCustomField / before today]( true )',
        ),
        array(
        'name'      => 'Display Period [ startline / referCustomField(Y-m-d H:i:s) / before today]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'startline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'datetime',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'datetime',
                    'meta_value' => date('Y-m-d H:i:s', strtotime('-5 days')),
        ),
        'content'   => 'Display Period [ startline / referCustomField(Y-m-d H:i:s) / before today]( true )',
        'expected'  => 'Display Period [ startline / referCustomField(Y-m-d H:i:s) / before today]( true )',
        ),
        // daysSincePublic /////////////////////////////////////////////////////////////////////.
        array(
        'name'      => 'Display Period [ daysSincePublic / direct / 10 days later]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'daysSincePublic',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => '10',
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ daysSincePublic / direct / 10 days later]( true )',
        'expected'  => 'Display Period [ daysSincePublic / direct / 10 days later]( true )',
        ),
        array(
        'name'      => 'Display Period [ daysSincePublic / direct / 5 days later]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'daysSincePublic',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => '5',
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ daysSincePublic / direct / 5 days later]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ daysSincePublic / direct / 3 days later]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'daysSincePublic',
                                'periodSpecificationMethod' => 'direct',
                                'periodDisplayValue'        => '3',
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ daysSincePublic / direct / 3 days later]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ daysSincePublic / referCustomField / 10 days later]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'daysSincePublic',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'number',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'number',
                    'meta_value' => '10',
        ),
        'content'   => 'Display Period [ daysSincePublic / referCustomField / 10 days later]( true )',
        'expected'  => 'Display Period [ daysSincePublic / referCustomField / 10 days later]( true )',
        ),
        array(
        'name'      => 'Display Period [ daysSincePublic / referCustomField / 5 days later]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'daysSincePublic',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'number',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'number',
                    'meta_value' => '5',
        ),
        'content'   => 'Display Period [ daysSincePublic / referCustomField / 5 days later]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ daysSincePublic / referCustomField / 3 days later]( false )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'daysSincePublic',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'number',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'number',
                    'meta_value' => '3',
        ),
        'content'   => 'Display Period [ daysSincePublic / referCustomField / 3 days later]( false )',
        'expected'  => '',
        ),
        array(
        'name'      => 'Display Period [ deadline / referCustomField / empty ]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => '',
                            ),
                        ),
        ),
        ),
        'content'   => 'Display Period [ deadline / referCustomField / empty ]( true )',
        'expected'  => 'Display Period [ deadline / referCustomField / empty ]( true )',
        ),
        array(
        'name'      => 'Display Period [ deadline / referCustomField / not date]( true )',
        'go_to'     => get_permalink($test_posts['event_post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array(
                                'periodDisplaySetting'      => 'deadline',
                                'periodSpecificationMethod' => 'referCustomField',
                                'periodReferCustomField'      => 'text',
                            ),
                        ),
        ),
        ),
        'test_meta' => array(
                    'post_id'    => $test_posts['event_post_id'],
                    'meta_key'   => 'text',
                    'meta_value' => 'text',
        ),
        'content'   => 'Display Period [ deadline / referCustomField / not date]( true )',
        'expected'  => 'Display Period [ deadline / referCustomField / not date]( true )',
        ),
        /******************************************
        * Language 
*/
        array(
        'name'      => 'Visible all languages (null)',
        'go_to'     => home_url(),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'language',
                            'values' => array( 'ifLanguage' => null ),
                        ),
        ),
        ),
        'content'   => 'Visible all languages',
        'expected'  => 'Visible all languages',
        ),
        array(
        'name'      => 'Visible all languages ()',
        'go_to'     => home_url(),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'language',
                            'values' => array( 'ifLanguage' => '' ),
                        ),
        ),
        ),
        'content'   => 'Visible all languages',
        'expected'  => 'Visible all languages',
        ),
        array(
        'name'      => 'Visible on en_US',
        'go_to'     => home_url(),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'language',
                            'values' => array( 'ifLanguage' => 'en_US' ),
                        ),
        ),
        ),
        'content'   => 'en_US',
        'expected'  => 'en_US',
        ),
        array(
        'name'      => 'Unvisible on en_US',
        'go_to'     => home_url(),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'language',
                            'values' => array( 'ifLanguage' => 'ja' ),
                        ),
        ),
        ),
        'content'   => 'Unvisible',
        'expected'  => '',
        ),
        /******************************************
        * Page Hierarchy 
*/
        // Page Type with hierarchy
        array(
        'name'      => 'Page Type - is_page with has_parent (child page)',
        'go_to'     => get_permalink($test_posts['child_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 
                                'ifPageType' => 'is_page',
                                'pageHierarchyType' => 'has_parent'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page with parent',
        'expected'  => 'Page with parent',
        ),
        array(
        'name'      => 'Page Type - is_page with has_parent (parent page)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 
                                'ifPageType' => 'is_page',
                                'pageHierarchyType' => 'has_parent'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page with parent',
        'expected'  => '',
        ),
        array(
        'name'      => 'Page Type - is_page with has_children (parent page)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 
                                'ifPageType' => 'is_page',
                                'pageHierarchyType' => 'has_children'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page with children',
        'expected'  => 'Page with children',
        ),
        array(
        'name'      => 'Page Type - is_page with has_children (child page)',
        'go_to'     => get_permalink($test_posts['child_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 
                                'ifPageType' => 'is_page',
                                'pageHierarchyType' => 'has_children'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page with children',
        'expected'  => '',
        ),
        array(
        'name'      => 'Page Type - is_page with no hierarchy restriction',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 
                                'ifPageType' => 'is_page',
                                'pageHierarchyType' => 'none'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page without hierarchy restriction',
        'expected'  => 'Page without hierarchy restriction',
        ),
        // Post Type with hierarchy
        array(
        'name'      => 'Post Type - page with has_parent (child page)',
        'go_to'     => get_permalink($test_posts['child_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 
                                'ifPostType' => 'page',
                                'pageHierarchyType' => 'has_parent'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page post type with parent',
        'expected'  => 'Page post type with parent',
        ),
        array(
        'name'      => 'Post Type - page with has_parent (parent page)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 
                                'ifPostType' => 'page',
                                'pageHierarchyType' => 'has_parent'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page post type with parent',
        'expected'  => '',
        ),
        array(
        'name'      => 'Post Type - page with has_children (parent page)',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 
                                'ifPostType' => 'page',
                                'pageHierarchyType' => 'has_children'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page post type with children',
        'expected'  => 'Page post type with children',
        ),
        array(
        'name'      => 'Post Type - page with has_children (child page)',
        'go_to'     => get_permalink($test_posts['child_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 
                                'ifPostType' => 'page',
                                'pageHierarchyType' => 'has_children'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page post type with children',
        'expected'  => '',
        ),
        array(
        'name'      => 'Post Type - page with no hierarchy restriction',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 
                                'ifPostType' => 'page',
                                'pageHierarchyType' => 'none'
                            ),
                        ),
        ),
        ),
        'content'   => 'Page post type without hierarchy restriction',
        'expected'  => 'Page post type without hierarchy restriction',
        ),
        // Non-page post types should not be affected by hierarchy
        array(
        'name'      => 'Post Type - post should not be affected by hierarchy',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postType',
                            'values' => array( 
                                'ifPostType' => 'post',
                                'pageHierarchyType' => 'has_parent'
                            ),
                        ),
        ),
        ),
        'content'   => 'Post should show regardless of hierarchy',
        'expected'  => 'Post should show regardless of hierarchy',
        ),
        // Non-page page types should not be affected by hierarchy
        array(
        'name'      => 'Page Type - is_single should not be affected by hierarchy',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 
                                'ifPageType' => 'is_single',
                                'pageHierarchyType' => 'has_parent'
                            ),
                        ),
        ),
        ),
        'content'   => 'Single should show regardless of hierarchy',
        'expected'  => 'Single should show regardless of hierarchy',
        ),
        		/******************************************
        * Taxonomy Condition 
*/
        // 投稿ページでのターム条件テスト
        		array(
		'name'      => 'Taxonomy condition - post with specific term',
		'go_to'     => get_permalink($test_posts['post_id']),
		'attribute' => array(
					'conditions' => array(
						array(
							'type'   => 'taxonomy',
							'values' => array(
								'taxonomy' => 'test_cat',
								'termIds' => array($test_posts['test_cat_term_1_id'])
							),
						),
		),
		),
		'content'   => 'Post with specific term',
		'expected'  => 'Post with specific term',
		),
        array(
        'name'      => 'Taxonomy condition - post with different term (should not show)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_2_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with different term',
        'expected'  => '',
        ),
        array(
        'name'      => 'Taxonomy condition - post with taxonomy but no term restriction',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array()
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with taxonomy but no term restriction',
        'expected'  => 'Post with taxonomy but no term restriction',
        ),
        array(
        'name'      => 'Taxonomy condition - post with different taxonomy (should not show)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat2',
                                'termIds' => array($test_posts['test_cat2_term_2_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with different taxonomy term',
        'expected'  => '',
        ),
        // タームアーカイブページでのターム条件テスト
        array(
        'name'      => 'Taxonomy condition - term archive page with matching term',
        'go_to'     => get_term_link($test_posts['test_cat_term_1_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Term archive with matching term',
        'expected'  => 'Term archive with matching term',
        ),
        array(
        'name'      => 'Taxonomy condition - term archive page with different term (should not show)',
        'go_to'     => get_term_link($test_posts['test_cat_term_1_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_2_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Term archive with different term',
        'expected'  => '',
        ),
        array(
        'name'      => 'Taxonomy condition - term archive page with taxonomy but no term restriction',
        'go_to'     => get_term_link($test_posts['test_cat_term_1_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array()
                            ),
                        ),
        ),
        ),
        'content'   => 'Term archive with taxonomy but no term restriction',
        'expected'  => 'Term archive with taxonomy but no term restriction',
        ),
        array(
        'name'      => 'Taxonomy condition - term archive page with different taxonomy (should not show)',
        'go_to'     => get_term_link($test_posts['test_cat_term_1_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat2',
                                'termIds' => array($test_posts['test_cat2_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Term archive with different taxonomy',
        'expected'  => '',
        ),
        // ターム条件の除外テスト
        array(
        'name'      => 'Taxonomy condition - exclusion with matching term',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Term exclusion with matching term',
        'expected'  => '',
        ),
        array(
        'name'      => 'Taxonomy condition - exclusion with non-matching term',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_2_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Term exclusion with non-matching term',
        'expected'  => 'Term exclusion with non-matching term',
        ),
        // ターム条件が設定されていない場合のテスト
        array(
        'name'      => 'Taxonomy condition - no taxonomy specified',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'none',
                                'termIds' => array()
                            ),
                        ),
        ),
        ),
        'content'   => 'No taxonomy specified',
        'expected'  => 'No taxonomy specified',
        ),
        // 複数ターム選択時の動作テスト
        array(
        'name'      => 'Taxonomy condition - multiple terms selected (should show if any match)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'], $test_posts['test_cat_term_2_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with multiple terms selected',
        'expected'  => 'Post with multiple terms selected',
        ),
        array(
        'name'      => 'Taxonomy condition - multiple terms from different taxonomies (should not show)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_2_id'], $test_posts['test_cat2_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with multiple terms from different taxonomies',
        'expected'  => '',
        ),
        // タームアーカイブページでの複数ターム選択テスト
        array(
        'name'      => 'Taxonomy condition - term archive with multiple terms selected',
        'go_to'     => get_term_link($test_posts['test_cat_term_1_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'], $test_posts['test_cat_term_2_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Term archive with multiple terms selected',
        'expected'  => 'Term archive with multiple terms selected',
        ),
        // タームが削除された場合の動作テスト
        array(
        'name'      => 'Taxonomy condition - deleted term should still work (term exists)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with existing term (should work)',
        'expected'  => 'Post with existing term (should work)',
        ),
        // タクソノミーが存在しない場合のエラーハンドリングテスト
        array(
        'name'      => 'Taxonomy condition - non-existent taxonomy should not break',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'non_existent_taxonomy',
                                'termIds' => array(999)
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with non-existent taxonomy',
        'expected'  => '',
        ),
        // 複数条件でのタクソノミー条件テスト
        array(
        'name'      => 'Taxonomy condition - combined with page type condition',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Single post with specific term',
        'expected'  => 'Single post with specific term',
        ),
        array(
        'name'      => 'Taxonomy condition - combined with page type condition (should not show)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array($test_posts['test_cat_term_1_id'])
                            ),
                        ),
        ),
        ),
        'content'   => 'Page with specific term (should not show)',
        'expected'  => '',
        ),
        // 空のタームID配列のテスト
        array(
        'name'      => 'Taxonomy condition - empty termIds array',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array()
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with empty termIds',
        'expected'  => 'Post with empty termIds',
        ),
        // 無効なタームIDのテスト
        array(
        'name'      => 'Taxonomy condition - invalid term ID',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'taxonomy',
                            'values' => array(
                                'taxonomy' => 'test_cat',
                                'termIds' => array(99999)
                            ),
                        ),
        ),
        ),
        'content'   => 'Post with invalid term ID',
        'expected'  => '',
        ),
        /******************************************
        * Else Block Tests
        */
        // elseブロックがない場合のテスト
        array(
        'name'      => 'No else block - condition met',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
        ),
        ),
        'content'   => 'Single post content',
        'expected'  => 'Single post content',
        ),
        array(
        'name'      => 'No else block - condition not met',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content',
        'expected'  => '',
        ),
        // elseブロックがある場合のテスト
        array(
        'name'      => 'With else block - condition met (show main content)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => 'Single post content',
        ),
        array(
        'name'      => 'With else block - condition not met (show else content)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        ),
        // 除外設定がある場合のelseブロックテスト
        array(
        'name'      => 'Exclusion with else block - condition met (show else content)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        ),
        array(
        'name'      => 'Exclusion with else block - condition not met (show main content)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'exclusion'  => true,
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => 'Single post content',
        ),
        // 複数条件でのelseブロックテスト
        array(
        'name'      => 'Multiple conditions with else block - all conditions met (show main content)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'post' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => 'Single post content',
        ),
        array(
        'name'      => 'Multiple conditions with else block - one condition not met (show else content)',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                        array(
                            'type'   => 'postType',
                            'values' => array( 'ifPostType' => 'page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        ),
        // 異なるHTMLパターンでのelseブロックテスト
        array(
        'name'      => 'Different HTML pattern - wp-block class',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div>',
        ),
        array(
        'name'      => 'Different HTML pattern - comment blocks',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<!-- wp:vk-blocks/dynamic-if-else --><div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div><!-- /wp:vk-blocks/dynamic-if-else -->',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content">Else block content</div></div><!-- /wp:vk-blocks/dynamic-if-else -->',
        ),
        // elseブロックの内容が空の場合のテスト
        array(
        'name'      => 'Empty else block content',
        'go_to'     => get_permalink($test_posts['post_id']),
        'attribute' => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_page' ),
                        ),
        ),
        ),
        'content'   => 'Single post content<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content"></div></div>',
        'expected'  => '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content"></div></div>',
        ),
        /******************************************
         * Legacy attributes saved as boolean values
         * 真偽値で保存された旧属性
*/
        // The legacy toggles are saved as boolean values, so they have to be detected as old attributes.
        // Every case below also carries an always true 'conditions' entry: when the old attributes are
        // not detected, the evaluation falls through to the new structure and the main content is always
        // returned, so the expected value tells which structure was actually evaluated.
        // The cases that expect an empty string are the ones that detect the regression.
        // 旧仕様のトグルは真偽値で保存されるため、旧属性として検出される必要がある。
        // 以下の各ケースには常に true になる 'conditions' も併せて指定しており、旧属性が検出されないと
        // 新構造の判定へ流れて必ずメインコンテンツが返るため、期待値でどちらの構造が評価されたか判別できる。
        // 回帰を検出できるのは、期待値が空文字のケース。
        array(
        'name'      => 'Legacy showOnlyLoginUser (boolean true) / not logged in',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'showOnlyLoginUser' => true,
                    'conditions'        => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'is_login'  => false,
        'content'   => 'Legacy showOnlyLoginUser (boolean true) / not logged in',
        'expected'  => '',
        ),
        array(
        'name'      => 'Legacy showOnlyLoginUser (boolean true) / logged in',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'showOnlyLoginUser' => true,
                    'conditions'        => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'is_login'  => true,
        'content'   => 'Legacy showOnlyLoginUser (boolean true) / logged in',
        'expected'  => 'Legacy showOnlyLoginUser (boolean true) / logged in',
        ),
        array(
        'name'      => 'Legacy showOnlyMobileDevice (boolean true) / mobile',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'showOnlyMobileDevice' => true,
                    'conditions'           => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'is_mobile' => true,
        'content'   => 'Legacy showOnlyMobileDevice (boolean true) / mobile',
        'expected'  => 'Legacy showOnlyMobileDevice (boolean true) / mobile',
        ),
        array(
        'name'      => 'Legacy showOnlyMobileDevice (boolean true) / non-mobile',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'showOnlyMobileDevice' => true,
                    'conditions'           => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'is_mobile' => false,
        'content'   => 'Legacy showOnlyMobileDevice (boolean true) / non-mobile',
        'expected'  => '',
        ),
        // A boolean false means "not specified", so it must not be detected as an old attribute.
        // 真偽値の false は「指定なし」なので、旧属性として検出してはいけない
        array(
        'name'      => 'Legacy showOnlyLoginUser (boolean false) / not logged in',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'showOnlyLoginUser' => false,
                    'conditions'        => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'is_login'  => false,
        'content'   => 'Legacy showOnlyLoginUser (boolean false) / not logged in',
        'expected'  => 'Legacy showOnlyLoginUser (boolean false) / not logged in',
        ),
        // Non boolean old attributes must keep flowing into the legacy structure as before.
        // 真偽値以外の旧属性は、従来どおり旧構造の判定へ流れる必要がある
        array(
        'name'      => 'Legacy ifPageType (string) is_single / page',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'ifPageType' => 'is_single',
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'content'   => 'Legacy ifPageType (string) is_single / page',
        'expected'  => '',
        ),
        array(
        'name'      => 'Legacy ifPageType (string) is_page / page',
        'go_to'     => get_permalink($test_posts['parent_page_id']),
        'attribute' => array(
                    'ifPageType' => 'is_page',
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'none' ),
                        ),
        ),
        ),
        'content'   => 'Legacy ifPageType (string) is_page / page',
        'expected'  => 'Legacy ifPageType (string) is_page / page',
        ),
        );

        // Add scope and exclusion cases to the front-end rendering checks.
        // 範囲と自身を除く設定を、同じ公開画面の判定ケースに加える。
        $page_scope_cases = array(
            array('selected', false, 'scope_parent_page_id', true),
            array('selected', false, 'scope_child_page_id', false),
            array('selected', false, 'scope_grandchild_page_id', false),
            array('selected', false, 'other_page_id', false),
            array('selected', true, 'scope_parent_page_id', true),
            array('selected', true, 'scope_child_page_id', false),
            array('selected', true, 'scope_grandchild_page_id', false),
            array('selected', true, 'other_page_id', false),
            array('direct_children', false, 'scope_parent_page_id', true),
            array('direct_children', false, 'scope_child_page_id', true),
            array('direct_children', false, 'scope_grandchild_page_id', false),
            array('direct_children', false, 'other_page_id', false),
            array('direct_children', true, 'scope_parent_page_id', false),
            array('direct_children', true, 'scope_child_page_id', true),
            array('direct_children', true, 'scope_grandchild_page_id', false),
            array('direct_children', true, 'other_page_id', false),
            array('all_descendants', false, 'scope_parent_page_id', true),
            array('all_descendants', false, 'scope_child_page_id', true),
            array('all_descendants', false, 'scope_grandchild_page_id', true),
            array('all_descendants', false, 'other_page_id', false),
            array('all_descendants', true, 'scope_parent_page_id', false),
            array('all_descendants', true, 'scope_child_page_id', true),
            array('all_descendants', true, 'scope_grandchild_page_id', true),
            array('all_descendants', true, 'other_page_id', false),
        );
        foreach ($page_scope_cases as $case) {
            list($scope, $exclude, $page_key, $expected) = $case;
            $tests[] = array(
                'name' => '選択ページの範囲 ' . $scope . ' / 自身を除く ' . ($exclude ? 'オン' : 'オフ') . ' / ' . $page_key,
                'go_to' => get_permalink($test_posts[$page_key]),
                'attribute' => array('conditions' => array(array(
                    'type' => 'pageType',
                    'values' => array(
                        'ifPageType' => 'is_page',
                        'pageIds' => array($test_posts['scope_parent_page_id']),
                        'pageSelectionScope' => $scope,
                        'excludeSelectedPages' => $exclude,
                    ),
                ))),
                'content' => 'Selected page scope',
                'expected' => $expected ? 'Selected page scope' : '',
            );
        }

        // Check hidden settings, legacy values, multiple selections, and hierarchy combinations.
        // 隠れた設定、古い保存値、複数選択と階層条件の組み合わせを確認する。
        $compatibility_cases = array(
            array('キーなし', array(), 'scope_parent_page_id', true),
            array('範囲 null', array('pageSelectionScope' => null), 'scope_parent_page_id', true),
            array('範囲空文字', array('pageSelectionScope' => ''), 'scope_child_page_id', false),
            array('範囲想定外', array('pageSelectionScope' => 'unknown'), 'scope_child_page_id', false),
            array('自身を除く null', array('excludeSelectedPages' => null), 'scope_parent_page_id', true),
            array('自身を除く空文字', array('pageSelectionScope' => 'all_descendants', 'excludeSelectedPages' => ''), 'scope_parent_page_id', true),
            array('自身を除く想定外', array('pageSelectionScope' => 'all_descendants', 'excludeSelectedPages' => 'unexpected'), 'scope_parent_page_id', true),
            array('自身を除く文字列', array('excludeSelectedPages' => 'true'), 'scope_parent_page_id', true),
            array('選択のみで自身を除く', array('pageSelectionScope' => 'selected', 'excludeSelectedPages' => true), 'scope_parent_page_id', true),
            array('全ページで設定無視', array('allPages' => true, 'pageSelectionScope' => 'all_descendants', 'excludeSelectedPages' => true), 'other_page_id', true),
            array('選択ゼロで設定無視', array('pageIds' => array(), 'pageSelectionScope' => 'all_descendants', 'excludeSelectedPages' => true), 'other_page_id', true),
            array('文字列IDの一致', array('pageIds' => (string) $test_posts['scope_parent_page_id']), 'scope_parent_page_id', true),
            array('文字列IDの子', array('pageIds' => (string) $test_posts['scope_parent_page_id'], 'pageSelectionScope' => 'direct_children'), 'scope_child_page_id', true),
            array('階層条件AND一致', array('pageSelectionScope' => 'all_descendants', 'pageHierarchyType' => 'has_parent'), 'scope_child_page_id', true),
            array('階層条件AND不一致', array('pageSelectionScope' => 'all_descendants', 'pageHierarchyType' => 'has_parent'), 'scope_parent_page_id', false),
            array('複数選択の子', array('pageIds' => array($test_posts['scope_parent_page_id'], $test_posts['other_page_id']), 'pageSelectionScope' => 'direct_children'), 'scope_child_page_id', true),
            array('複数選択の自身除外', array('pageIds' => array($test_posts['scope_parent_page_id'], $test_posts['scope_child_page_id']), 'pageSelectionScope' => 'all_descendants', 'excludeSelectedPages' => true), 'scope_child_page_id', false),
            array('複数選択の孫', array('pageIds' => array($test_posts['scope_parent_page_id'], $test_posts['scope_child_page_id']), 'pageSelectionScope' => 'all_descendants', 'excludeSelectedPages' => true), 'scope_grandchild_page_id', true),
        );
        foreach ($compatibility_cases as $case) {
            list($name, $extra_values, $page_key, $expected) = $case;
            $values = array_merge(array(
                'ifPageType' => 'is_page',
                'pageIds' => array($test_posts['scope_parent_page_id']),
            ), $extra_values);
            $tests[] = array(
                'name' => '固定ページの互換性 ' . $name,
                'go_to' => get_permalink($test_posts[$page_key]),
                'attribute' => array('conditions' => array(array('type' => 'pageType', 'values' => $values))),
                'content' => 'Page compatibility',
                'expected' => $expected ? 'Page compatibility' : '',
            );
        }
        $tests[] = array(
            'name' => '投稿タイプの固定ページには新設定を適用しない',
            'go_to' => get_permalink($test_posts['other_page_id']),
            'attribute' => array('conditions' => array(array('type' => 'postType', 'values' => array(
                'ifPostType' => 'page',
                'pageIds' => array($test_posts['scope_parent_page_id']),
                'pageSelectionScope' => 'all_descendants',
                'excludeSelectedPages' => true,
            )))),
            'content' => 'Post type page',
            'expected' => 'Post type page',
        );
        $tests[] = array(
            'name' => '旧属性を優先し新しいページ範囲を適用しない',
            'go_to' => get_permalink($test_posts['other_page_id']),
            'attribute' => array(
                'ifPageType' => 'is_page',
                'conditions' => array(array('type' => 'pageType', 'values' => array(
                    'ifPageType' => 'is_page',
                    'pageIds' => array($test_posts['scope_parent_page_id']),
                    'pageSelectionScope' => 'all_descendants',
                ))),
            ),
            'content' => 'Legacy page',
            'expected' => 'Legacy page',
        );

        foreach ( $tests as $test ) {

            if (isset($test['options']) ) {
                foreach ( $test['options'] as $option => $value ) {
                    update_option($option, $value);
                }
            }

            if (isset($test['test_meta']) && isset($test['test_meta']['post_id']) ) {
                update_post_meta(
                    $test['test_meta']['post_id'],
                    $test['test_meta']['meta_key'],
                    $test['test_meta']['meta_value']
                );
            }

            print PHP_EOL;
            $this->go_to($test['go_to']);

            // ユーザーエージェントを設定
            if (isset($test['user_agent'])) {
                $_SERVER['HTTP_USER_AGENT'] = $test['user_agent'];
            }

            if (! empty($test['user']) ) {
                print 'user : ' . get_current_user_id() . PHP_EOL;
                if ('not-log-in' === $test['user'] ) {
                    // ログアウト.
                    wp_set_current_user(0);
                } else {
                    $user = get_user_by('login', $test['user']);
                    if ($user ) {
                        wp_set_current_user($user->ID);
                    } else {
                        // ユーザーが存在しない場合は、テスト用にユーザーを作成するか、管理者ユーザーを使用
                        $admin_user = get_user_by('login', 'vektor');
                        if ($admin_user ) {
                            wp_set_current_user($admin_user->ID);
                        } else {
                            // 管理者ユーザーも存在しない場合は、ID 1を使用（通常は管理者）
                            wp_set_current_user(1);
                        }
                        print 'Warning: User "' . $test['user'] . '" not found, using fallback user.' . PHP_EOL;
                    }
                }
                $actual = vk_dynamic_if_block_render($test['attribute'], $test['content']);
                // ユーザーをリセット.
                wp_set_current_user(0);
            } elseif (isset($test['is_login']) ) {
                wp_set_current_user($test['is_login'] ? $login_user_id : 0);
                $actual = vk_dynamic_if_block_render($test['attribute'], $test['content']);
                wp_set_current_user(0);
            } elseif (isset($test['is_mobile'])) {
                add_filter('wp_is_mobile', function() use ($test) {
                    return $test['is_mobile'];
                });
                $actual = vk_dynamic_if_block_render($test['attribute'], $test['content']);
                remove_all_filters('wp_is_mobile');
            } else {
                $actual = vk_dynamic_if_block_render($test['attribute'], $test['content']);
            }

            print 'Page : ' . esc_html($test['name']) . PHP_EOL;
            print 'locale : ' . esc_html(get_locale()) . PHP_EOL;
            print 'go_to : ' . esc_html($test['go_to']) . PHP_EOL;
            if (isset($test['test_meta']) && isset($test['test_meta']['post_id']) ) {
                print 'meta : ' . esc_html(get_post_meta($test['test_meta']['post_id'], $test['test_meta']['meta_key'], true)) . PHP_EOL;
            }
            $this->assertSame($test['expected'], $actual, $test['name']);

            if (isset($test['options']) ) {
                foreach ( $test['options'] as $option => $value ) {
                    delete_option($option);
                }
            }
        }

        wp_delete_post($test_posts['front_page_id'], true);
        wp_delete_post($test_posts['home_page_id'], true);
    }

    /**
     * Test for the detection of conditions that depend on the request state.
     * リクエスト状態に依存する条件が含まれるかの判定テスト
     *
     * Returns true when the block contains a condition that depends on the device type, login state,
     * user capability, current time or language, because the display judgement result must not be
     * cached across requests.
     * 端末種別・ログイン状態・ユーザー権限・時刻・言語に依存する条件を含む場合、
     * 表示判定の結果をリクエストをまたいでキャッシュしてはいけないため true を返す。
     */
    public function test_vk_dynamic_if_block_has_request_state_condition()
    {
        // Test cases.
        // テストの配列
        $test_cases = array(
            array(
                'test_condition_name' => '条件が空の配列の場合 => false',
                'attributes'          => array(),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '属性が配列でない場合 => false',
                'attributes'          => 'not-an-array',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'conditions が配列でない場合 => false',
                'attributes'          => array( 'conditions' => 'not-an-array' ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'conditions がページタイプのみの場合 => false',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                    ),
                ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'conditions が投稿の項目のみの場合 => false',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'postField',
                            'values' => array(
                                'postField' => 'excerpt',
                            ),
                        ),
                    ),
                ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'conditions に端末種別が含まれる場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'mobileDevice',
                            'values' => array( 'showOnlyMobileDevice' => 'mobileOnly' ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'conditions にログイン状態が含まれる場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'loginUser',
                            'values' => array( 'showOnlyLoginUser' => true ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'conditions にユーザー権限が含まれる場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'userRole',
                            'values' => array( 'userRole' => array( 'editor' ) ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'conditions に期間指定が含まれる場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'period',
                            'values' => array( 'periodDisplaySetting' => 'deadline' ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'conditions に言語が含まれる場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'language',
                            'values' => array( 'ifLanguage' => 'en_US' ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'ネストされた条件の中だけに端末種別がある場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'pageType',
                            'values' => array( 'ifPageType' => 'is_single' ),
                        ),
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'mobileDevice',
                                    'values' => array( 'showOnlyMobileDevice' => 'pcOnly' ),
                                ),
                            ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '2階層ネストされた条件の中だけにログイン状態がある場合 => true',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'conditions' => array(
                                        array(
                                            'type'   => 'loginUser',
                                            'values' => array( 'showOnlyLoginUser' => true ),
                                        ),
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'ネストされた条件がリクエスト状態に依存しない場合 => false',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'postType',
                                    'values' => array( 'ifPostType' => 'post' ),
                                ),
                            ),
                        ),
                    ),
                ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'groups の中だけにユーザー権限がある場合 => true',
                'attributes'          => array(
                    'groups' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'userRole',
                                    'values' => array( 'userRole' => array( 'administrator' ) ),
                                ),
                            ),
                        ),
                    ),
                ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性でユーザー権限が指定されている場合 => true',
                'attributes'          => array( 'userRole' => array( 'editor' ) ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性でユーザー権限が空配列の場合 => false',
                'attributes'          => array( 'userRole' => array() ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '旧属性でログインユーザーのみ表示が指定されている場合 => true',
                'attributes'          => array( 'showOnlyLoginUser' => true ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性でログインユーザーのみ表示が空文字の場合 => false',
                'attributes'          => array( 'showOnlyLoginUser' => '' ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '旧属性で言語が指定されている場合 => true',
                'attributes'          => array( 'ifLanguage' => 'en_US' ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性で言語が none の場合 => false',
                'attributes'          => array( 'ifLanguage' => 'none' ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '旧属性で期間指定（公開終了日時）が指定されている場合 => true',
                'attributes'          => array( 'periodDisplaySetting' => 'deadline' ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性で期間指定が none の場合 => false',
                'attributes'          => array( 'periodDisplaySetting' => 'none' ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '旧属性で端末種別がモバイル端末のみ（旧トグルON）の場合 => true',
                'attributes'          => array( 'showOnlyMobileDevice' => true ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性で端末種別が mobileOnly の場合 => true',
                'attributes'          => array( 'showOnlyMobileDevice' => 'mobileOnly' ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性で端末種別が pcOnly の場合 => true',
                'attributes'          => array( 'showOnlyMobileDevice' => 'pcOnly' ),
                'expected'            => true,
            ),
            array(
                'test_condition_name' => '旧属性で端末種別が none（指定なし）の場合 => false',
                'attributes'          => array( 'showOnlyMobileDevice' => 'none' ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '旧属性で端末種別が false（旧トグルOFF）の場合 => false',
                'attributes'          => array( 'showOnlyMobileDevice' => false ),
                'expected'            => false,
            ),
            array(
                'test_condition_name' => '旧属性でリクエスト状態に依存しない条件のみの場合 => false',
                'attributes'          => array(
                    'ifPageType'      => 'is_single',
                    'ifPostType'      => 'post',
                    'customFieldName' => 'test_field',
                ),
                'expected'            => false,
            ),
        );

        foreach ( $test_cases as $case ) {
            // Run the function under test.
            // テスト関数実行
            $actual = vk_dynamic_if_block_has_request_state_condition($case['attributes']);

            // Check the expected value.
            // 期待値テスト
            $this->assertSame($case['expected'], $actual, $case['test_condition_name']);
        }
    }

    /**
     * Test whether the cache is used with the new attribute structure.
     * 新しい属性構造でのキャッシュ利用有無のテスト
     *
     * The cache is neither read nor written when the block contains a condition that depends on the
     * request state, and is used as before when it does not.
     * リクエスト状態に依存する条件を含む場合はキャッシュの読み書きを行わず、
     * 含まない場合は従来どおりキャッシュを利用することを確認する。
     */
    public function test_vk_dynamic_if_block_render_conditions()
    {
        // Content that contains an else block, and the output expected when the condition is met / not met.
        // else ブロックを含むコンテンツと、条件成立時・不成立時それぞれの出力
        $content     = '<p>main</p><div class="vk-dynamic-if-else-block__content">else</div>';
        $main_output = '<p>main</p>';
        $else_output = '<div class="vk-dynamic-if-else-block__content">else</div>';

        // Condition that is always true (page type not specified).
        // 常に true になる条件（ページ種別の指定なし）
        $not_request_state_condition = array(
            'type'   => 'pageType',
            'values' => array( 'ifPageType' => 'none' ),
        );

        // Test cases.
        // テストの配列
        // seed           : value stored into the cache before rendering (not stored when null)
        // expected       : expected result of the rendering
        // expected_cache : expected value stored in the cache after rendering (not checked when the key is absent)
        // seed         : レンダー前にキャッシュへ仕込む値（null なら仕込まない）
        // expected     : レンダー結果の期待値
        // expected_cache : レンダー後にキャッシュへ保存されている値の期待値（キーが無い場合は検証しない）
        $test_cases = array(
            array(
                'test_condition_name' => 'リクエスト状態に依存しない条件で、逆の値をキャッシュに仕込んだ場合 => キャッシュが使われて else が返る',
                'attributes'          => array(
                    'conditions' => array( $not_request_state_condition ),
                    'exclusion'  => false,
                ),
                'seed'                => 'false',
                'expected'            => $else_output,
            ),
            array(
                'test_condition_name' => 'リクエスト状態に依存しない条件で、キャッシュが空の場合 => 判定結果がキャッシュへ保存される',
                'attributes'          => array(
                    'conditions' => array( $not_request_state_condition ),
                    'exclusion'  => false,
                ),
                'seed'                => null,
                'expected'            => $main_output,
                'expected_cache'      => 'true',
            ),
            array(
                'test_condition_name' => 'ログイン状態の条件を含み、逆の値をキャッシュに仕込んだ場合 => 仕込み値は使われず main が返る',
                'attributes'          => array(
                    'conditions' => array(
                        $not_request_state_condition,
                        array(
                            'type'   => 'loginUser',
                            'values' => array( 'showOnlyLoginUser' => false ),
                        ),
                    ),
                    'exclusion'  => false,
                ),
                'seed'                => 'false',
                'expected'            => $main_output,
            ),
            array(
                'test_condition_name' => 'ログイン状態の条件を含み、キャッシュが空の場合 => キャッシュへ保存されない',
                'attributes'          => array(
                    'conditions' => array(
                        $not_request_state_condition,
                        array(
                            'type'   => 'loginUser',
                            'values' => array( 'showOnlyLoginUser' => false ),
                        ),
                    ),
                    'exclusion'  => false,
                ),
                'seed'                => null,
                'expected'            => $main_output,
                'expected_cache'      => false,
            ),
            array(
                'test_condition_name' => 'ネストされた条件の中だけに端末種別があり、逆の値をキャッシュに仕込んだ場合 => 仕込み値は使われず main が返る',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'conditions' => array(
                                array(
                                    'type'   => 'mobileDevice',
                                    'values' => array( 'showOnlyMobileDevice' => 'pcOnly' ),
                                ),
                            ),
                        ),
                    ),
                    'exclusion'  => false,
                ),
                'seed'                => 'false',
                'expected'            => $main_output,
            ),
            array(
                'test_condition_name' => '言語の条件を含み、逆の値をキャッシュに仕込んだ場合 => 仕込み値は使われず main が返る',
                'attributes'          => array(
                    'conditions' => array(
                        array(
                            'type'   => 'language',
                            'values' => array( 'ifLanguage' => get_locale() ),
                        ),
                    ),
                    'exclusion'  => false,
                ),
                'seed'                => 'false',
                'expected'            => $main_output,
            ),
        );

        // The cases that contain a device type condition assume a PC environment, so fix it explicitly.
        // 端末種別の条件を含むケースが PC 環境であることを前提にしているため、明示的に固定する
        add_filter('wp_is_mobile', '__return_false');

        foreach ( $test_cases as $case ) {
            // Build the cache key with the same helper as the render function.
            // レンダー関数と同じヘルパーでキャッシュキーを組み立てる
            $cache_key = vk_dynamic_if_block_get_cache_key($case['attributes'], $content, 'vk_dynamic_if_block_');

            // Delete the leftover of the previous case before storing the value.
            // 前のケースの残りを消してから仕込む
            wp_cache_delete($cache_key, 'vk_dynamic_if_block');
            if ($case['seed'] !== null ) {
                wp_cache_set($cache_key, $case['seed'], 'vk_dynamic_if_block', 60);
            }

            // Run the function under test.
            // テスト関数実行
            $actual = vk_dynamic_if_block_render_conditions($case['attributes'], $content);

            // Check the expected value.
            // 期待値テスト
            $this->assertSame($case['expected'], $actual, $case['test_condition_name']);

            // Check whether the value was written into the cache.
            // キャッシュへの書き込み有無テスト
            if (array_key_exists('expected_cache', $case) ) {
                $this->assertSame(
                    $case['expected_cache'],
                    wp_cache_get($cache_key, 'vk_dynamic_if_block'),
                    $case['test_condition_name']
                );
            }

            // Clean up.
            // 後始末
            wp_cache_delete($cache_key, 'vk_dynamic_if_block');
        }

        remove_all_filters('wp_is_mobile');
    }

    /**
     * Test whether the cache is used with the legacy attribute structure.
     * 旧属性構造でのキャッシュ利用有無のテスト
     *
     * The cache is neither read nor written when the block contains a condition that depends on the
     * request state, and is used as before when it does not.
     * リクエスト状態に依存する条件を含む場合はキャッシュの読み書きを行わず、
     * 含まない場合は従来どおりキャッシュを利用することを確認する。
     */
    public function test_vk_dynamic_if_block_render_old_attributes()
    {
        // Content that contains an else block, and the output expected when the condition is met / not met.
        // else ブロックを含むコンテンツと、条件成立時・不成立時それぞれの出力
        $content     = '<p>main</p><div class="vk-dynamic-if-else-block__content">else</div>';
        $main_output = '<p>main</p>';
        $else_output = '<div class="vk-dynamic-if-else-block__content">else</div>';

        // Test cases.
        // テストの配列
        $test_cases = array(
            array(
                'test_condition_name' => '旧属性でリクエスト状態に依存しない条件のみ、逆の値をキャッシュに仕込んだ場合 => キャッシュが使われて else が返る',
                'attributes'          => array(
                    'ifPageType' => 'none',
                    'exclusion'  => false,
                ),
                'seed'                => 'false',
                'expected'            => $else_output,
            ),
            array(
                'test_condition_name' => '旧属性でリクエスト状態に依存しない条件のみ、キャッシュが空の場合 => 判定結果がキャッシュへ保存される',
                'attributes'          => array(
                    'ifPageType' => 'none',
                    'exclusion'  => false,
                ),
                'seed'                => null,
                'expected'            => $main_output,
                'expected_cache'      => 'true',
            ),
            array(
                'test_condition_name' => '旧属性で言語を指定し、逆の値をキャッシュに仕込んだ場合 => 仕込み値は使われず main が返る',
                'attributes'          => array(
                    'ifLanguage' => get_locale(),
                    'exclusion'  => false,
                ),
                'seed'                => 'false',
                'expected'            => $main_output,
            ),
            array(
                'test_condition_name' => '旧属性でログインユーザーのみ表示を指定し（未ログイン）、逆の値をキャッシュに仕込んだ場合 => 仕込み値は使われず else が返る',
                'attributes'          => array(
                    'showOnlyLoginUser' => true,
                    'exclusion'         => false,
                ),
                'seed'                => 'true',
                'expected'            => $else_output,
            ),
            array(
                'test_condition_name' => '旧属性で端末種別に PC 表示のみを指定し、キャッシュが空の場合 => キャッシュへ保存されない',
                'attributes'          => array(
                    'showOnlyMobileDevice' => 'pcOnly',
                    'exclusion'            => false,
                ),
                'seed'                => null,
                'expected'            => $main_output,
                'expected_cache'      => false,
            ),
        );

        // Make sure that nobody is logged in (premise of the login user condition cases).
        // 未ログイン状態であることを保証する（ログインユーザー条件のケースの前提）
        wp_set_current_user(0);

        // The cases that contain a device type condition assume a PC environment, so fix it explicitly.
        // 端末種別の条件を含むケースが PC 環境であることを前提にしているため、明示的に固定する
        add_filter('wp_is_mobile', '__return_false');

        foreach ( $test_cases as $case ) {
            // Build the cache key with the same helper as the render function.
            // レンダー関数と同じヘルパーでキャッシュキーを組み立てる
            $cache_key = vk_dynamic_if_block_get_cache_key($case['attributes'], $content, 'vk_dynamic_if_block_old_');

            // Delete the leftover of the previous case before storing the value.
            // 前のケースの残りを消してから仕込む
            wp_cache_delete($cache_key, 'vk_dynamic_if_block');
            if ($case['seed'] !== null ) {
                wp_cache_set($cache_key, $case['seed'], 'vk_dynamic_if_block', 60);
            }

            // Run the function under test.
            // テスト関数実行
            $actual = vk_dynamic_if_block_render_old_attributes($case['attributes'], $content);

            // Check the expected value.
            // 期待値テスト
            $this->assertSame($case['expected'], $actual, $case['test_condition_name']);

            // Check whether the value was written into the cache.
            // キャッシュへの書き込み有無テスト
            if (array_key_exists('expected_cache', $case) ) {
                $this->assertSame(
                    $case['expected_cache'],
                    wp_cache_get($cache_key, 'vk_dynamic_if_block'),
                    $case['test_condition_name']
                );
            }

            // Clean up.
            // 後始末
            wp_cache_delete($cache_key, 'vk_dynamic_if_block');
        }

        remove_all_filters('wp_is_mobile');
    }

    /**
     * Test for the judgement of whether the editor reads the inner blocks template from the block type settings.
     * エディタが子ブロックの初期配置（template）をブロックの設定から読むかの判定テスト
     *
     * Without the Gutenberg plugin, WordPress 7.2 is supported only for the final release and release
     * candidates, and 7.3 or later is supported even for pre-releases.
     * With the Gutenberg plugin, only its version is used and the WordPress version is ignored.
     * Gutenberg プラグインが無い場合、WordPress 7.2 は正式版とリリース候補だけを対応とし、
     * 7.3 以降はプレリリースでも対応とする。
     * Gutenberg プラグインがある場合はそのバージョンだけで判定し、WordPress のバージョンは見ない。
     */
    public function test_vk_dynamic_if_block_is_block_type_template_supported()
    {
        // Test cases.
        // テストの配列
        $test_cases = array(
            // Without the Gutenberg plugin: before 7.2. / Gutenberg プラグインが無い場合: 7.2 より前
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.1 の場合 => false',
                'wp_version'          => '7.1',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.1.3 の場合 => false',
                'wp_version'          => '7.1.3',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.1.5 の場合 => false',
                'wp_version'          => '7.1.5',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.1-RC1 の場合 => false',
                'wp_version'          => '7.1-RC1',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            // Without the Gutenberg plugin: 7.2 final releases and release candidates.
            // Gutenberg プラグインが無い場合: 7.2 の正式版とリリース候補
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2 の場合 => true',
                'wp_version'          => '7.2',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2.0 の場合 => true',
                'wp_version'          => '7.2.0',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2.1 の場合 => true',
                'wp_version'          => '7.2.1',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-RC1 の場合 => true',
                'wp_version'          => '7.2-RC1',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-RC2 の場合 => true',
                'wp_version'          => '7.2-RC2',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2.1-RC1 の場合 => true',
                'wp_version'          => '7.2.1-RC1',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-rc2（小文字）の場合 => true',
                'wp_version'          => '7.2-rc2',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            // Without the Gutenberg plugin: other 7.2 pre-releases.
            // Gutenberg プラグインが無い場合: 7.2 のそれ以外のプレリリース
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-alpha の場合 => false',
                'wp_version'          => '7.2-alpha',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-alpha-61000 の場合 => false',
                'wp_version'          => '7.2-alpha-61000',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2.0-alpha の場合 => false',
                'wp_version'          => '7.2.0-alpha',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-beta1 の場合 => false',
                'wp_version'          => '7.2-beta1',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-unknown の場合 => false',
                'wp_version'          => '7.2-unknown',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-src の場合 => false',
                'wp_version'          => '7.2-src',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.2-RC（数字なし）の場合 => false',
                'wp_version'          => '7.2-RC',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            // Without the Gutenberg plugin: 7.3 or later. / Gutenberg プラグインが無い場合: 7.3 以降
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.3-alpha の場合 => true',
                'wp_version'          => '7.3-alpha',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 7.3-unknown の場合 => true',
                'wp_version'          => '7.3-unknown',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress 8.0-alpha の場合 => true',
                'wp_version'          => '8.0-alpha',
                'gutenberg_version'   => '',
                'expected'            => true,
            ),
            // Without the Gutenberg plugin: unexpected values. / Gutenberg プラグインが無い場合: 想定外の値
            array(
                'test_condition_name' => 'Gutenberg なし・WordPress のバージョンが空文字の場合 => false',
                'wp_version'          => '',
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'WordPress のバージョンが文字列でない場合 => false',
                'wp_version'          => null,
                'gutenberg_version'   => '',
                'expected'            => false,
            ),
            // With the Gutenberg plugin, the WordPress version is ignored.
            // Gutenberg プラグインがある場合は WordPress のバージョンを見ない
            array(
                'test_condition_name' => 'Gutenberg 23.7.9・WordPress 7.2 の場合 => false',
                'wp_version'          => '7.2',
                'gutenberg_version'   => '23.7.9',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg 23.8.0・WordPress 7.1 の場合 => true',
                'wp_version'          => '7.1',
                'gutenberg_version'   => '23.8.0',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg 23.8.0-rc.1・WordPress 7.2 の場合 => false',
                'wp_version'          => '7.2',
                'gutenberg_version'   => '23.8.0-rc.1',
                'expected'            => false,
            ),
            array(
                'test_condition_name' => 'Gutenberg 24.0.0・WordPress 7.1.3 の場合 => true',
                'wp_version'          => '7.1.3',
                'gutenberg_version'   => '24.0.0',
                'expected'            => true,
            ),
            array(
                'test_condition_name' => 'Gutenberg 23.8.0・WordPress のバージョンが空文字の場合 => true',
                'wp_version'          => '',
                'gutenberg_version'   => '23.8.0',
                'expected'            => true,
            ),
        );

        foreach ( $test_cases as $case ) {
            // Run the function under test.
            // テスト関数実行
            $actual = vk_dynamic_if_block_is_block_type_template_supported($case['wp_version'], $case['gutenberg_version']);

            // Check the expected value.
            // 期待値テスト
            $this->assertSame($case['expected'], $actual, $case['test_condition_name']);
        }
    }

    /**
     * Test for the data passed to the editor script.
     * エディタのスクリプトへ渡すデータのテスト
     *
     * Checks the value telling whether the editor reads the inner blocks template from the block type
     * settings. wp_localize_script() turns the boolean into a string, and src/index.js compares it with '1'.
     * 子ブロックの初期配置をブロックの設定から読むかどうかの値を確認する。
     * wp_localize_script() で真偽値は文字列になり、src/index.js は '1' と比べて判定する。
     */
    public function test_vk_dynamic_if_block_set_localize_script()
    {
        global $wp_version;

        // The expected values assume that the Gutenberg plugin is not active.
        // 期待値は Gutenberg プラグインが無効な環境を前提にしている
        if (defined('GUTENBERG_VERSION')) {
            $this->markTestSkipped('The expected values assume that the Gutenberg plugin is not active.');
        }

        // Test cases.
        // テストの配列
        $test_cases = array(
            array(
                'test_condition_name' => 'WordPress 7.1.3 の場合 => 空文字（未対応）',
                'wp_version'          => '7.1.3',
                'expected'            => '',
            ),
            array(
                'test_condition_name' => 'WordPress 7.2 の場合 => 1（対応）',
                'wp_version'          => '7.2',
                'expected'            => '1',
            ),
            array(
                'test_condition_name' => 'WordPress 7.2-RC2 の場合 => 1（対応）',
                'wp_version'          => '7.2-RC2',
                'expected'            => '1',
            ),
        );

        /**
         * Return an error instead of sending the request for the language options to WordPress.org.
         * 言語の選択肢を取得する WordPress.org への通信を行わず、エラーを返す。
         *
         * @return WP_Error Error that stops the request. / 通信を止めるエラー。
         */
        $block_http_request = function () {
            return new WP_Error('http_request_blocked', 'HTTP requests are blocked in this test.');
        };
        add_filter('pre_http_request', $block_http_request);

        // Keep the original version and the original registration of the editor script (a copy, or
        // false when it was not registered) to restore them even when an assertion fails.
        // 失敗した場合も元に戻せるよう、元のバージョンとエディタのスクリプトの元の登録内容
        // （登録されていなければ false）の写しを控えておく
        $original_wp_version = $wp_version;
        $registered_script   = wp_scripts()->query('vk-dynamic-if-block', 'registered');
        $original_script     = $registered_script ? clone $registered_script : false;

        try {
            foreach ( $test_cases as $case ) {
                // Register the editor script again so that the localized data starts empty.
                // 渡すデータが空の状態から始まるよう、エディタのスクリプトを登録し直す
                wp_deregister_script('vk-dynamic-if-block');
                wp_register_script('vk-dynamic-if-block', 'https://example.com/index.js', array(), '1.0.0', false);

                // Run the function under test with the WordPress version of this case.
                // このケースの WordPress のバージョンでテスト関数実行
                $wp_version = $case['wp_version'];
                vk_dynamic_if_block_set_localize_script();

                // Read the value from "var vkDynamicIfBlockLocalizeData = {...};".
                // 「var vkDynamicIfBlockLocalizeData = {...};」から値を取り出す
                $data      = (string) wp_scripts()->get_data('vk-dynamic-if-block', 'data');
                $localized = preg_match('/var vkDynamicIfBlockLocalizeData = (\{.*\});/s', $data, $matches)
                    ? json_decode($matches[1], true)
                    : array();
                $actual    = isset($localized['isBlockTypeTemplateSupported']) ? $localized['isBlockTypeTemplateSupported'] : null;

                // Check the expected value.
                // 期待値テスト
                $this->assertSame($case['expected'], $actual, $case['test_condition_name']);
            }
        } finally {
            // Clean up.
            // 後始末
            $wp_version = $original_wp_version;
            remove_filter('pre_http_request', $block_http_request);

            // Put the editor script back to its registration state before the test.
            // エディタのスクリプトをテスト前の登録状態に戻す
            wp_deregister_script('vk-dynamic-if-block');
            if (false !== $original_script) {
                wp_scripts()->registered['vk-dynamic-if-block'] = $original_script;
            }
        }
    }

}
