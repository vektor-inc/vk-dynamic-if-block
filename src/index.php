<?php

/**
 * Dynamic If Block
 *
 * @package vektor-inc/vk-dynamic-if-block
 */

// WordPress functions are available in this context
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
// phpcs:disable WordPress.WP.Functions

use VektorInc\VK_Helpers\VkHelpers;

/**
 * Get the request's else boundary marker. / リクエスト共通の else の切れ目を取得する。
 *
 * Returns the same marker within a request and a new one when the request start time changes.
 * 同じリクエストの間は同じ目印を返し、リクエストの開始時刻が変わったら新しい目印を返す。
 *
 * @return string HTML comment marker. / HTML コメントの目印。
 */
function vk_dynamic_if_block_get_else_marker() {
	static $marker              = null;
	static $marker_request_time = null;
	// Identify the request by its start time. / リクエストを開始時刻で識別する。
	$request_time = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? $_SERVER['REQUEST_TIME_FLOAT'] : '';
	if ( null === $marker || $request_time !== $marker_request_time ) {
		$marker              = '<!-- vk-dynamic-if-render-' . bin2hex( random_bytes( 16 ) ) . ' -->';
		$marker_request_time = $request_time;
	}
	return $marker;
}

/**
 * Get the request's else boundary attribute. / リクエスト共通の else の切れ目を表す属性を取得する。
 *
 * @return string Temporary HTML attribute. / 一時的な HTML 属性。
 */
function vk_dynamic_if_block_get_else_attribute() {
	return ' data-vk-dynamic-if-else="' . hash( 'sha256', vk_dynamic_if_block_get_else_marker() ) . '"';
}

/**
 * Mark an else result with a comment and attribute. / コメントと属性で else の開始位置を付ける。
 *
 * @param string $content Rendered HTML. / 描画済み HTML。
 * @return string HTML with an else boundary. / else の切れ目を含む HTML。
 */
function vk_dynamic_if_block_mark_else_content( $content ) {
	$whitespace_length = strspn( $content, " \t\n\r\f\v" );
	if ( strlen( $content ) === $whitespace_length ) {
		return $content;
	}
	// Keep the boundary when an ancestor removes HTML comments. / 祖先が HTML コメントを削除しても切れ目を残す。
	$marked = preg_replace( '/^((?>\s*<!--.*?-->)*+\s*<[a-z][a-z0-9:-]*)(?=[\s\/>])/is', '$1' . vk_dynamic_if_block_get_else_attribute(), $content, 1 );
	if ( null !== $marked ) {
		$content = $marked;
	}
	return substr( $content, 0, $whitespace_length ) . vk_dynamic_if_block_get_else_marker() . substr( $content, $whitespace_length );
}
add_filter( 'render_block_vk-blocks/dynamic-if-else', 'vk_dynamic_if_block_mark_else_content', PHP_INT_MAX );

/**
 * Mark a Custom HTML result that starts with an else wrapper. / else の外枠で始まる Custom HTML ブロックの出力に else の切れ目を付ける。
 *
 * Leading whitespace and HTML comments are skipped before the wrapper.
 * 外枠より前にある先頭の空白と HTML コメントは読み飛ばす。
 * Accepts: <div class=" with a wrapper class followed by a quote or HTML whitespace, no angle brackets in class, whitespace-separated boolean/quoted/unquoted attributes, and a closing > or />; quoted attribute values may contain < and >.
 * 受理する: <div class=" と外枠クラスで始まり、クラス名の直後が引用符か HTML の空白、class 内に山括弧なし、空白区切りの値なし・引用符付き・引用符なし属性、終端が > か /> の形。引用符付きの後続属性値には < と > を含んでよい。
 * Rejects: other tag case, attribute order or class quoting, non-wrapper first class tokens, unclosed tags/quotes, missing attribute separators, and invalid attribute names or unquoted values.
 * 受理しない: タグ名の大文字、属性順・class の引用符が異なる形、先頭クラスが外枠クラスと異なる形、閉じていないタグ・引用符、属性間の区切りなし、文法に合わない属性名・引用符なし属性値。
 *
 * @param mixed $content Rendered HTML. / 描画済み HTML。
 * @return mixed HTML with an else boundary, or the received value as is. / else の切れ目を含む HTML。対象外は受け取った値のまま。
 */
function vk_dynamic_if_block_mark_html_else_content( $content ) {
	if ( ! is_string( $content ) ) {
		return $content;
	}
	// Position after leading whitespace and comments, or after whitespace only if the pattern fails. / 先頭の空白とコメントの後の位置。正規表現が失敗したときは空白の後。
	// Same pattern as vk_dynamic_if_block_mark_else_content(); change both together. / vk_dynamic_if_block_mark_else_content() と同じ形のため、変えるときは両方そろえる。
	$prefix_length = strspn( $content, " \t\n\r\f\v" );
	if ( 1 === preg_match( '/^(?>\s*<!--.*?-->)*+\s*/s', $content, $prefix_match ) ) {
		$prefix_length = strlen( $prefix_match[0] );
	}
	// Match complete attributes and the tag terminator without backtracking. / 属性とタグ終端を、後戻りせずに照合する。
	$wrapper_pattern = <<<'REGEX'
~\G(?=[^>]*+>)<div[ ]class="(?:vk-dynamic-if-else-block|wp-block-vk-blocks-dynamic-if-else)
(?:[\x20\t\n\f\r][^"<>]*+)?+"
(?:
	[\x20\t\n\f\r]++[^\s"'<>/=]++
	(?:[\x20\t\n\f\r]*+=[\x20\t\n\f\r]*+(?:"[^"]*+"|'[^']*+'|[^\s"'=<>`]++))?+
)*+
[\x20\t\n\f\r]*+/?+>
~x
REGEX;
	if ( 1 === preg_match( $wrapper_pattern, $content, $wrapper_match, 0, $prefix_length ) ) {
		return vk_dynamic_if_block_mark_else_content( $content );
	}
	return $content;
}
add_filter( 'render_block_core/html', 'vk_dynamic_if_block_mark_html_else_content', PHP_INT_MAX );

/**
 * Remove request markers from rendered content. / 描画結果からリクエストの目印を取り除く。
 *
 * @param string $content Rendered HTML. / 描画済み HTML。
 * @return string HTML without request markers. / リクエストの目印を含まない HTML。
 */
function vk_dynamic_if_block_remove_else_markers( $content ) {
	return str_replace( array( vk_dynamic_if_block_get_else_marker(), vk_dynamic_if_block_get_else_attribute() ), '', $content );
}

/**
 * Select a branch using the first remaining else boundary. / 出力に残った最初の else の切れ目で分岐を選ぶ。
 *
 * @param array         $attributes Block attributes. / ブロック属性。
 * @param string        $content Block content. / ブロックの中身。
 * @param WP_Block|null $block Rendered instance, if available. / 描画するインスタンス。直接呼び出す場合は省略可。
 * @return string Rendered HTML. / 描画済み HTML。
 */
function vk_dynamic_if_block_render( $attributes, $content, $block = null ) {
	// Restore boundaries before every condition/cache path uses them. / 各条件・キャッシュ経路で使う前に切れ目を復元する。
	$content = preg_replace( '/(<[a-z][a-z0-9:-]*)' . preg_quote( vk_dynamic_if_block_get_else_attribute(), '/' ) . '/i', vk_dynamic_if_block_get_else_marker() . '$1', $content );
	// Keep request markers out of persistent cache keys. / リクエストの目印を永続キャッシュのキーから除く。
	$cache_content = vk_dynamic_if_block_remove_else_markers( $content );
	$else_marker   = $block instanceof WP_Block ? vk_dynamic_if_block_get_else_marker() : null;
	if ( null === $else_marker ) {
		$content = $cache_content;
	}
	$result = vk_dynamic_if_block_render_attributes( $attributes, $content, $cache_content, $else_marker );
	// Inner Dynamic If instances finish their own boundaries first. / 内側の Dynamic If は自分の切れ目を先に処理し終える。
	return vk_dynamic_if_block_remove_else_markers( $result );
}

/**
 * Block Render function
 * 属性に応じてブロックの表示を判定する。
 *
 * @param array       $attributes Block attributes. / ブロック属性。
 * @param string      $content Block content. / ブロックの中身。
 * @param string|null $cache_content HTML without request markers for cache keys. / キャッシュキー用の目印を含まない HTML。
 * @param string|null $else_marker Owned else marker, empty if absent, null for legacy lookup. / 所属する else の目印。空は else なし、null は旧検索。
 *
 * @return string Rendered content. / 描画した内容。
 */
function vk_dynamic_if_block_render_attributes($attributes, $content, $cache_content = null, $else_marker = null)
{
    $attributes_default = array(
        'ifPageType'                => 'none',
        'ifPostType'                => 'none',
        'ifLanguage'                => 'none',
        'userRole'                  => array(),
        'postAuthor'                => 0,
        'customFieldName'           => '',
        'customFieldRule'           => 'valueExists',
        'customFieldValue'          => '',
        'exclusion'                 => false,
        'periodDisplaySetting'      => 'none',
        'periodSpecificationMethod' => 'direct',
        'periodDisplayValue'        => '',
        'periodReferCustomField'    => '',
        'showOnlyLoginUser'         => '',
        'showOnlyMobileDevice'      => '',
        'conditions'                => array(),
    );
    $attributes         = array_merge($attributes_default, $attributes);

    // 古い属性のチェック
    $old_attributes = [
        'customFieldName',
        'ifPageType',
        'ifPostType',
        'ifLanguage',
        'userRole',
        'postAuthor',
        'periodDisplaySetting',
        'showOnlyLoginUser',
        'showOnlyMobileDevice'
    ];

    $has_old_attributes = false;
    foreach ($old_attributes as $attr) {
        // 属性が存在し、空でなく、'none'でもない場合のみ古い属性とみなす
        if (isset($attributes[ $attr ])) {
            $value = $attributes[ $attr ];
            if (is_array($value)) {
                // 配列の場合は空でないかチェック
                if (!empty($value)) {
                    $has_old_attributes = true;
                    break;
                }
            } elseif (is_string($value) || is_numeric($value)) {
                // 文字列や数値の場合は空でなく、'none'でもないかチェック
                if (!empty($value) && $value !== 'none' && $value !== 0) {
                    $has_old_attributes = true;
                    break;
                }
            } elseif (is_bool($value)) {
                // A value saved by the legacy toggle is treated as an old attribute only when it is true.
                // false (as well as an unset value or an empty string) means "no restriction",
                // so it is not treated as an old attribute.
                // 旧トグル（真偽値）で保存された値は true のときだけ旧属性とみなす。
                // false（および未設定・空文字）は「指定なし」なので旧属性扱いにしない
                if (true === $value) {
                    $has_old_attributes = true;
                    break;
                }
            }
        }
    }

    // 古い属性が存在する場合は古い構造で処理（新しいconditionsやgroupsを無視）
    if ($has_old_attributes) {
        return vk_dynamic_if_block_render_old_attributes(
            $attributes,
            $content,
            $cache_content,
            $else_marker
        );
    }

    // conditionsが明示的に設定されている場合は新しい構造を優先
    if (! empty($attributes['conditions'])) {
        return vk_dynamic_if_block_render_conditions(
            $attributes,
            $content,
            $cache_content,
            $else_marker
        );
    }

    // groupsが設定されている場合はgroupsを使用
    if (! empty($attributes['groups'])) {
        return vk_dynamic_if_block_render_groups(
            $attributes,
            $content
        );
    }

    // 条件が設定されていない場合はコンテンツを表示
    return $content;
}

/**
 * Render the dynamic if block with groups.
 *
 * @param array  $attributes Block attributes.
 * @param string $content    Block content.
 *
 * @return string Rendered content.
 */
function vk_dynamic_if_block_render_groups($attributes, $content)
{
    $groups = $attributes['groups'];
    $groupOperator = $attributes['groupOperator'] ?? 'and';
    $exclusion = $attributes['exclusion'];

    $display = true;
    foreach ($groups as $group_index => $group) {
        $conditions = $group['conditions'] ?? [];

        if (empty($conditions)) {
            $group_result = true;
        } else {
            $group_result = true;
            foreach ($conditions as $condition) {
                $group_result = $group_result
                && vk_dynamic_if_block_evaluate_condition($condition);
            }
        }

        // inverted属性を考慮
        if (isset($group['inverted']) && $group['inverted']) {
            $group_result = !$group_result;
        }

        if ($group_index === 0) {
            $display = $group_result;
        } else {
            $display = $groupOperator === 'and'
                ? $display && $group_result
                : $display || $group_result;
        }
    }

    $final_result = ($exclusion ? !$display : $display);

    return $final_result ? $content : '';
}



/**
 * Render the dynamic if block with conditions.
 * 条件配列に従って Dynamic If を描画する。
 *
 * @param array       $attributes Block attributes. / ブロック属性。
 * @param string      $content Block content. / ブロックの中身。
 * @param string|null $cache_content HTML without request markers for cache keys. / キャッシュキー用の目印を含まない HTML。
 * @param string|null $else_marker Owned else marker, empty if absent, null for legacy lookup. / 所属する else の目印。空は else なし、null は旧検索。
 *
 * @return string Rendered content. / 描画した内容。
 */
function vk_dynamic_if_block_render_conditions($attributes, $content, $cache_content = null, $else_marker = null)
{
    if (empty($attributes['conditions'])) {
        return $content;
    }

    // Conditions that depend on per-request state must not be cached across requests.
    // リクエストごとに変わる状態に依存する条件は、リクエストをまたいでキャッシュしてはいけない
    $skip_cache = vk_dynamic_if_block_has_request_state_condition($attributes);

    $cache_key = '';
    if (! $skip_cache) {
        // 条件評価の結果をキャッシュするためのキーを生成
        $cache_key = vk_dynamic_if_block_get_cache_key($attributes, $cache_content ?? $content, 'vk_dynamic_if_block_');

        // キャッシュから結果を取得
        $cached_result = wp_cache_get($cache_key, 'vk_dynamic_if_block');
        if ($cached_result !== false) {
            // キャッシュされた結果を使用
            if ($cached_result === 'true') {
                return vk_dynamic_if_block_extract_content_without_else($content, $else_marker);
            } elseif ($cached_result === 'false') {
                return vk_dynamic_if_block_extract_else_content($content, $else_marker);
            }
        }
    }

    $conditionOperator = $attributes['conditionOperator'] ?? 'and';
    $display = true;
    foreach ($attributes['conditions'] as $index => $condition) {
        // ネストされた条件構造を処理
        if (isset($condition['conditions']) && is_array($condition['conditions'])) {
            $group_result = true;
            foreach ($condition['conditions'] as $nested_condition) {
                $nested_result = vk_dynamic_if_block_evaluate_condition(
                    $nested_condition
                );
                $group_result = $group_result && $nested_result;
            }
            $result = $group_result;

            // inverted属性を考慮
            if (isset($condition['inverted']) && $condition['inverted']) {
                $result = !$result;
            }
        } else {
            $result = vk_dynamic_if_block_evaluate_condition(
                $condition
            );
        }

        if ($index === 0) {
            $display = $result;
        } else {
            $display = $conditionOperator === 'and'
            ? $display && $result
            : $display || $result;
        }
    }

    $final_result = ($attributes['exclusion'] ? !$display : $display);

    if (! $skip_cache) {
        // 結果をキャッシュに保存（1分間有効）
        wp_cache_set($cache_key, $final_result ? 'true' : 'false', 'vk_dynamic_if_block', 60);
    }


    // elseブロックの処理
    if ($final_result) {
        // 条件に合致する場合：elseブロックを除いたコンテンツを表示
        $result_content = vk_dynamic_if_block_extract_content_without_else($content, $else_marker);


        return $result_content;
    } else {
        // 条件に合致しない場合：elseブロックの内容のみを表示
        $result_content = vk_dynamic_if_block_extract_else_content($content, $else_marker);


        return $result_content;
    }
}

/**
 * Render the dynamic if block with old attributes structure.
 * 旧属性に従って Dynamic If を描画する。
 *
 * @param array       $attributes Block attributes. / ブロック属性。
 * @param string      $content Block content. / ブロックの中身。
 * @param string|null $cache_content HTML without request markers for cache keys. / キャッシュキー用の目印を含まない HTML。
 * @param string|null $else_marker Owned else marker, empty if absent, null for legacy lookup. / 所属する else の目印。空は else なし、null は旧検索。
 *
 * @return string Rendered content. / 描画した内容。
 */
function vk_dynamic_if_block_render_old_attributes($attributes, $content, $cache_content = null, $else_marker = null)
{
    // Conditions that depend on per-request state must not be cached across requests.
    // リクエストごとに変わる状態に依存する条件は、リクエストをまたいでキャッシュしてはいけない
    $skip_cache = vk_dynamic_if_block_has_request_state_condition($attributes);

    $cache_key = '';
    if (! $skip_cache) {
        // 条件評価の結果をキャッシュするためのキーを生成
        $cache_key = vk_dynamic_if_block_get_cache_key($attributes, $cache_content ?? $content, 'vk_dynamic_if_block_old_');

        // キャッシュから結果を取得
        $cached_result = wp_cache_get($cache_key, 'vk_dynamic_if_block');
        if ($cached_result !== false) {
            // キャッシュされた結果を使用
            if ($cached_result === 'true') {
                return vk_dynamic_if_block_extract_content_without_else($content, $else_marker);
            } elseif ($cached_result === 'false') {
                return vk_dynamic_if_block_extract_else_content($content, $else_marker);
            }
        }
    }

    $display = true;

    // Page Type Check
    if (!empty($attributes['ifPageType']) && $attributes['ifPageType'] !== 'none') {
        $page_type = $attributes['ifPageType'];
        $page_checks = [
            'is_front_page' => is_front_page(),
            'is_single' => is_single(),
            'is_page' => is_page(),
            'is_singular' => is_singular(),
            'is_home' => is_home() && !is_front_page(),
            'is_post_type_archive' => is_post_type_archive() && !is_year()
                && !is_month() && !is_date(),
            'is_category' => is_category(),
            'is_tag' => is_tag(),
            'is_tax' => is_tax(),
            'is_year' => is_year(),
            'is_month' => is_month(),
            'is_date' => is_date(),
            'is_author' => is_author(),
            'is_search' => is_search(),
            'is_404' => is_404(),
            'is_archive' => is_archive()
        ];

        if (is_string($page_type) && isset($page_checks[$page_type])) {
            $display = $display && $page_checks[$page_type];
        }
    }

    // Post Type Check
    if (!empty($attributes['ifPostType']) && $attributes['ifPostType'] !== 'none') {
        $post_type = $attributes['ifPostType'];
        $current_type = get_post_type();

        if (empty($current_type)) {
            if (is_post_type_archive()) {
                $current_type = get_query_var('post_type');
            } elseif (is_home() && !is_front_page()) {
                $current_type = 'post';
            } elseif (is_front_page()) {
                $current_type = 'page';
            }
        }

        $display = $display && ($current_type === $post_type);
    }

    // Language Check
    if (!empty($attributes['ifLanguage']) && $attributes['ifLanguage'] !== 'none') {
        $language = $attributes['ifLanguage'];
        $display = $display && ($language === get_locale());
    }

    // User Role Check
    if (!empty($attributes['userRole'])) {
        $user_roles = $attributes['userRole'];
        // userRoleが配列でない場合は配列に変換
        if (!is_array($user_roles)) {
            $user_roles = array($user_roles);
        }
        $current_user = wp_get_current_user();
        $display = $display && is_user_logged_in() && array_intersect($current_user->roles, $user_roles);
    }

    // Post Author Check
    if (!empty($attributes['postAuthor']) && $attributes['postAuthor'] !== 0) {
        $author = (int)$attributes['postAuthor'];
        $author_id = (int)get_post_field('post_author', get_the_ID());
        $display = $display && ($author === 0 || is_author($author)
            || (is_singular() && $author_id === $author));
    }

    // Custom Field Check
    if (!empty($attributes['customFieldName'])) {
        $field_name = $attributes['customFieldName'];
        $field_value = get_post_meta(get_the_ID(), $field_name, true);
        $rule = $attributes['customFieldRule'] ?? 'valueExists';
        $expected_value = $attributes['customFieldValue'] ?? '';

        switch ($rule) {
            case 'valueExists':
                $display = $display && ($field_value || $field_value === '0');
                break;
            case 'valueEquals':
                $display = $display && ($field_value === $expected_value);
                break;
        }
    }

    // Period Check
    if (!empty($attributes['periodDisplaySetting']) && $attributes['periodDisplaySetting'] !== 'none') {
        $setting = $attributes['periodDisplaySetting'];
        $method = $attributes['periodSpecificationMethod'] ?? 'direct';
        $value = $attributes['periodDisplayValue'] ?? '';
        $refer_field = $attributes['periodReferCustomField'] ?? '';

        $checkers = [
            'deadline' => 'vk_dynamic_if_block_check_deadline',
            'startline' => 'vk_dynamic_if_block_check_startline',
            'daysSincePublic' => 'vk_dynamic_if_block_check_days_since_public'
        ];

        if (isset($checkers[$setting])) {
            $period_result = $checkers[$setting]($method, $value, $refer_field);
            $display = $display && $period_result;
        }
    }

    // Login User Check
    if (!empty($attributes['showOnlyLoginUser'])) {
        $display = $display && is_user_logged_in();
    }

    // Mobile Device Check
    // Delegate the three-value judgement (No restriction / Mobile Devices Only / PC Only) to the shared function.
    // 「指定なし／モバイル端末のみ表示／PC表示のみ」の3値判定を共通関数に委譲する
    $display = $display && vk_dynamic_if_block_check_mobile_device($attributes);

    // Exclusion Check
    $final_result = ($attributes['exclusion'] ? !$display : $display);

    if (! $skip_cache) {
        // 結果をキャッシュに保存（1分間有効）
        wp_cache_set($cache_key, $final_result ? 'true' : 'false', 'vk_dynamic_if_block', 60);
    }

    // elseブロックの処理
    if ($final_result) {
        // 条件に合致する場合：elseブロックを除いたコンテンツを表示
        $result_content = vk_dynamic_if_block_extract_content_without_else($content, $else_marker);


        return $result_content;
    } else {
        // 条件に合致しない場合：elseブロックの内容のみを表示
        $result_content = vk_dynamic_if_block_extract_else_content($content, $else_marker);

        return $result_content;
    }
}

/**
 * Build the cache key for the display judgement.
 *
 * Built from the block attributes and content, current post ID, queried object ID and class,
 * query variables with database placeholders restored, and page type flags.
 * Each value is a separate item so that IDs such as 1 + 23 and 12 + 3 do not collide.
 * ブロックの属性・中身、表示中の投稿 ID、クエリ対象の ID とクラス名、
 * データベースの置換文字列を元に戻したクエリ変数、ページ種別から作る。
 * ID は連結せず項目ごとに分け、1 と 23・12 と 3 が同じにならないようにする。
 *
 * @param array  $attributes Block attributes. / ブロックの属性。
 * @param string $content    Block content. / ブロックの中身。
 * @param string $prefix     Key prefix. / キーの接頭辞。
 *
 * @return string Cache key. / キャッシュキー。
 */
function vk_dynamic_if_block_get_cache_key($attributes, $content, $prefix)
{
    global $wp_query, $wpdb;

    // Restore percent signs so request-specific placeholders do not change the cache key.
    // リクエスト固有の置換文字列で保存鍵が変わらないよう、パーセント記号に戻す。
    $query_vars = $wp_query->query_vars;
    $placeholder = $wpdb->placeholder_escape();
    array_walk_recursive(
        $query_vars,
        static function (&$value) use ($wpdb, $placeholder) {
            if (is_string($value) && false !== strpos($value, $placeholder)) {
                $value = $wpdb->remove_placeholder_escape($value);
            }
        }
    );

    $queried_object = get_queried_object();
    // IDs alone collide on ID-less pages and between different object types.
    // IDだけでは、IDのないページや異なるオブジェクト種別の間で衝突する。
    $context = array(
        'post_id' => get_the_ID(),
        'queried_object_id' => get_queried_object_id(),
        'queried_object_class' => is_object($queried_object) ? get_class($queried_object) : '',
        'query_vars' => $query_vars,
        'page_type_flags' => array(
            'is_front_page' => is_front_page(),
            'is_home' => is_home(),
            'is_singular' => is_singular(),
            'is_archive' => is_archive(),
            'is_search' => is_search(),
            'is_404' => is_404(),
        ),
    );

    return $prefix . md5(serialize(array($attributes, $content, $context)));
}

/**
 * Get the condition types that depend on per-request state.
 *
 * The result of these condition types changes per request even when the block attributes,
 * the block content and the current post are exactly the same, because they depend on the
 * device, the login state, the capability of the current user, the current time, or the
 * locale of the visitor.
 * They must never be shared between requests through a persistent object cache.
 *
 * これらの条件タイプは、ブロックの属性・中身・表示中の投稿がまったく同じでも、
 * 端末種別・ログイン状態・ユーザー権限・現在時刻・訪問者の言語に依存するため、
 * リクエストごとに結果が変わる。
 * 永続オブジェクトキャッシュでリクエストをまたいで共有してはいけない。
 *
 * @return array List of condition type slugs. / 条件タイプのスラッグ一覧。
 */
function vk_dynamic_if_block_get_request_state_condition_types()
{
    return array(
        // Device type (wp_is_mobile()). / 端末種別（wp_is_mobile()）
        'mobileDevice',
        // Login state (is_user_logged_in()). / ログイン状態（is_user_logged_in()）
        'loginUser',
        // Capability of the current user. / 現在のユーザーの権限
        'userRole',
        // Current time. / 現在時刻
        'period',
        // Locale. get_locale() goes through the 'locale' filter, so multilingual plugins
        // such as Polylang and WPML make it vary by visitor.
        // 言語。get_locale() は 'locale' フィルターを通るため、Polylang や WPML などの
        // 多言語プラグインが入った環境では訪問者ごとに値が変わる
        'language',
    );
}

/**
 * Check whether the given condition list contains a request state dependent condition.
 *
 * Each element of the list may hold a nested condition list under the 'conditions' key,
 * so the list is scanned recursively.
 *
 * 各要素は 'conditions' キーに入れ子の条件配列を持つことがあるため、再帰的に走査する。
 *
 * @param mixed $conditions Condition list. / 条件の配列。
 *
 * @return bool True when at least one request state dependent condition is found. / リクエスト状態に依存する条件が1つでもあれば true。
 */
function vk_dynamic_if_block_has_request_state_condition_in_conditions($conditions)
{
    if (! is_array($conditions)) {
        return false;
    }

    $request_state_types = vk_dynamic_if_block_get_request_state_condition_types();

    foreach ($conditions as $condition) {
        if (! is_array($condition)) {
            continue;
        }

        // Check the condition type of this element. / この要素自身の条件タイプを判定する
        if (isset($condition['type']) && in_array($condition['type'], $request_state_types, true)) {
            return true;
        }

        // Scan the nested condition list. / 入れ子の条件配列を走査する
        if (
            isset($condition['conditions'])
            && vk_dynamic_if_block_has_request_state_condition_in_conditions($condition['conditions'])
        ) {
            return true;
        }
    }

    return false;
}

/**
 * Check whether the given block attributes contain a request state dependent condition.
 *
 * Supports both the current attribute structure ('conditions' / 'groups') and the legacy
 * attribute structure, so that both render functions can share this single judgement.
 *
 * 現行の属性構造（'conditions' / 'groups'）と旧属性構造の両方に対応し、
 * 2つのレンダー関数が同じ判定を共有できるようにしている。
 *
 * @param mixed $attributes Block attributes. / ブロックの属性。
 *
 * @return bool True when the block must not be cached. / キャッシュしてはいけない場合に true。
 */
function vk_dynamic_if_block_has_request_state_condition($attributes)
{
    if (! is_array($attributes)) {
        return false;
    }

    // Current structure: the 'conditions' list. / 現行構造: 'conditions' の配列
    if (
        isset($attributes['conditions'])
        && vk_dynamic_if_block_has_request_state_condition_in_conditions($attributes['conditions'])
    ) {
        return true;
    }

    // Current structure: each group holds its own 'conditions' list. / 現行構造: 各グループが持つ 'conditions' の配列
    if (isset($attributes['groups']) && is_array($attributes['groups'])) {
        foreach ($attributes['groups'] as $group) {
            if (
                is_array($group)
                && isset($group['conditions'])
                && vk_dynamic_if_block_has_request_state_condition_in_conditions($group['conditions'])
            ) {
                return true;
            }
        }
    }

    // Legacy structure: capability of the current user. / 旧構造: 現在のユーザーの権限
    if (! empty($attributes['userRole'])) {
        return true;
    }

    // Legacy structure: login state. / 旧構造: ログイン状態
    if (! empty($attributes['showOnlyLoginUser'])) {
        return true;
    }

    // Legacy structure: locale.
    // Matches the evaluation in vk_dynamic_if_block_render_old_attributes(), which skips
    // the check when the value is empty or 'none' ("no restriction").
    // 旧構造: 言語。vk_dynamic_if_block_render_old_attributes() の評価と同じく、
    // 空値と 'none'（指定なし）のときは判定自体が行われないため対象外とする
    if (! empty($attributes['ifLanguage']) && 'none' !== $attributes['ifLanguage']) {
        return true;
    }

    // Legacy structure: current time.
    // 'none' and empty values mean "no restriction", so they are not request state dependent.
    // 旧構造: 現在時刻。'none' や空値は「指定なし」なのでリクエスト状態に依存しない
    if (! empty($attributes['periodDisplaySetting']) && 'none' !== $attributes['periodDisplaySetting']) {
        return true;
    }

    // Legacy structure: device type.
    // Only the values that actually restrict the display are treated as request state dependent,
    // in the same way as vk_dynamic_if_block_check_mobile_device().
    // 旧構造: 端末種別。vk_dynamic_if_block_check_mobile_device() と同じく、
    // 実際に表示を制限する値のみをリクエスト状態に依存するものとして扱う
    $device_type = $attributes['showOnlyMobileDevice'] ?? false;
    if (true === $device_type || 'mobileOnly' === $device_type || 'pcOnly' === $device_type) {
        return true;
    }

    return false;
}

/**
 * Evaluate a single condition.
 *
 * @param array $condition Condition to evaluate.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_evaluate_condition($condition)
{
    $type = $condition['type'] ?? '';
    $values = $condition['values'] ?? [];

    switch ($type) {
        case 'pageType':
            return vk_dynamic_if_block_check_page_type($values);
        case 'postType':
            return vk_dynamic_if_block_check_post_type($values);
        case 'taxonomy':
            return vk_dynamic_if_block_check_taxonomy($values);
        case 'language':
            return vk_dynamic_if_block_check_language($values);
        case 'userRole':
            return vk_dynamic_if_block_check_user_role($values);
        case 'postAuthor':
            return vk_dynamic_if_block_check_post_author($values);
        case 'customField':
            return vk_dynamic_if_block_check_custom_field($values);
        case 'postField':
            return vk_dynamic_if_block_check_post_field($values);
        case 'period':
            return vk_dynamic_if_block_check_period($values);
        case 'loginUser':
            return vk_dynamic_if_block_check_login_user($values);
        case 'mobileDevice':
            return vk_dynamic_if_block_check_mobile_device($values);
        default:
            return true;
    }
}

/**
 * Check page type condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_page_type($values)
{
    $page_type = $values['ifPageType'] ?? '';
    if (empty($page_type) || $page_type === 'none') {
        return true;
    }

    $page_checks = [
        'is_front_page' => is_front_page(),
        'is_single' => is_single(),
        'is_page' => is_page(),
        'is_singular' => is_singular(),
        'is_home' => is_home() && !is_front_page(),
        'is_post_type_archive' => is_post_type_archive() && !is_year()
            && !is_month() && !is_date(),
        'is_category' => is_category(),
        'is_tag' => is_tag(),
        'is_tax' => is_tax(),
        'is_year' => is_year(),
        'is_month' => is_month(),
        'is_date' => is_date(),
        'is_author' => is_author(),
        'is_search' => is_search(),
        'is_404' => is_404(),
        'is_archive' => is_archive()
    ];

    // $page_typeが文字列でない場合はエラーを回避
    if (!is_string($page_type)) {
        return false;
    }

    $result = $page_checks[$page_type] ?? false;

    // is_pageの場合、階層条件と特定のページID条件もチェック
    if ($page_type === 'is_page') {
        if (!$result) {
            return false;
        }

        $page_ids = $values['pageIds'] ?? [];
        $all_pages = $values['allPages'] ?? false;

        if ($all_pages) {
            // 「全ての固定ページ」が選択されている場合
            $hierarchy_type = $values['pageHierarchyType'] ?? '';
            if (!empty($hierarchy_type) && $hierarchy_type !== 'none') {
                return vk_dynamic_if_block_check_page_hierarchy($values);
            }
            return true; // 全ての固定ページで表示
        } elseif (!empty($page_ids)) {
            // 特定のページIDが指定されている場合
            $current_page_id = get_the_ID();
            if (!$current_page_id) {
                return false;
            }

            // ページIDが配列でない場合は配列に変換
            if (!is_array($page_ids)) {
                $page_ids = [$page_ids];
            }

            // 現在のページIDが指定されたページIDのいずれかと一致するかチェック
            $page_match = in_array($current_page_id, $page_ids);

            // Include child pages or all subpages, excluding selected pages themselves when requested.
            // 範囲を子ページ・配下に広げ、設定があれば選択したページ自身を除く。
            $selection_scope = $values['pageSelectionScope'] ?? 'selected';
            if ($selection_scope === 'direct_children' || $selection_scope === 'all_descendants') {
                if ($page_match && ($values['excludeSelectedPages'] ?? false) === true) {
                    $page_match = false;
                } elseif (!$page_match) {
                    $ancestor_ids = $selection_scope === 'direct_children'
                        ? array(get_post_field('post_parent', $current_page_id))
                        : get_post_ancestors($current_page_id);
                    $normalized_page_ids = array_filter(array_map(
                        'absint',
                        $page_ids
                    ));
                    $page_match = (bool) array_intersect($normalized_page_ids, $ancestor_ids);
                }
            }

            // 階層条件もチェック
            $hierarchy_type = $values['pageHierarchyType'] ?? '';
            if (!empty($hierarchy_type) && $hierarchy_type !== 'none') {
                $hierarchy_match = vk_dynamic_if_block_check_page_hierarchy($values);
                return $page_match && $hierarchy_match;
            }

            return $page_match;
        } else {
            // 特定のページIDが指定されていない場合は、階層条件のみチェック
            $hierarchy_type = $values['pageHierarchyType'] ?? '';
            if (!empty($hierarchy_type) && $hierarchy_type !== 'none') {
                return vk_dynamic_if_block_check_page_hierarchy($values);
            }
        }
    }

    return $result;
}

/**
 * Check post type condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_post_type( $values )
{
    $post_type = $values[ 'ifPostType' ] ?? '';
    if ( empty( $post_type ) || $post_type === 'none' ) {
        return true;
    }

    // VkHelpersを使用してより確実に投稿タイプを取得
    if ( class_exists( VkHelpers::class ) && is_callable( [ VkHelpers::class, 'get_post_type_info' ] ) ) {
        $post_type_info = VkHelpers::get_post_type_info();
        $current_type = $post_type_info[ 'slug' ] ?? get_post_type();
    } else {
        // VkHelpersが存在しない場合はWordPress標準関数を使用
        $current_type = get_post_type();
        if ( empty( $current_type ) ) {
            // アーカイブページの場合
            if ( is_post_type_archive() ) {
                $current_type = get_query_var( 'post_type' );
            } elseif ( is_home() && !is_front_page() ) {
                $current_type = 'post';
            } elseif ( is_front_page() ) {
                $current_type = 'page';
            }
        }
    }

    // 投稿タイプが一致しない場合はfalse
    if ( $current_type !== $post_type ) {
        return false;
    }

    // 固定ページの場合、階層条件もチェック
    if ( $post_type === 'page' ) {
        $hierarchy_type = $values[ 'pageHierarchyType' ] ?? '';
        if ( !empty( $hierarchy_type ) && $hierarchy_type !== 'none' ) {
            return vk_dynamic_if_block_check_page_hierarchy( $values );
        }
    }

    return true;
}

/**
 * Check language condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_language($values)
{
    $language = $values['ifLanguage'] ?? '';
    if (empty($language) || $language === 'none') {
        return true;
    }

    return $language === get_locale();
}

/**
 * Check user role condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_user_role($values)
{
    $user_roles = $values['userRole'] ?? [];
    // userRoleが配列でない場合は配列に変換
    if (!is_array($user_roles)) {
        $user_roles = array($user_roles);
    }
    if (empty($user_roles)) {
        return true;
    }

    $current_user = wp_get_current_user();
    return is_user_logged_in() && array_intersect($current_user->roles, $user_roles);
}

/**
 * Check post author condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_post_author($values)
{
    $author = $values['postAuthor'] ?? 0;
    if (empty($author)) {
        return true;
    }

    $author_id = (int)get_post_field('post_author', get_the_ID());
    $author = (int)$author;
    return $author === 0 || is_author($author)
        || (is_singular() && $author_id === $author);
}

/**
 * Check custom field condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_custom_field($values)
{
    $field_name = $values['customFieldName'] ?? '';
    if (empty($field_name) || !get_the_ID()) {
        return true;
    }

    $field_value = get_post_meta(get_the_ID(), $field_name, true);
    $rule = $values['customFieldRule'] ?? 'valueExists';
    $expected_value = $values['customFieldValue'] ?? '';

    switch ($rule) {
        case 'valueExists':
            return $field_value || $field_value === '0';
        case 'valueEquals':
            return $field_value === $expected_value;
        default:
            return true;
    }
}

/**
 * Check post field condition.
 *
 * Judges whether a field of the current post (the excerpt or the featured image) is set.
 * When the field is 'none', empty or unknown, the condition means "no restriction".
 * A page without a current post (404, search results with no hits, etc.) is treated as "not set".
 *
 * 表示中の投稿の項目（抜粋・アイキャッチ画像）が設定されているかを判定する。
 * 項目が 'none'・空・未知の値のときは「条件なし」とする。
 * 表示中の投稿が無いページ（404・検索結果0件など）は「設定されていない」として扱う。
 *
 * @param array $values Condition values. / 条件の値。
 *
 * @return bool Evaluation result. / 判定結果。
 */
function vk_dynamic_if_block_check_post_field($values)
{
    $field = $values['postField'] ?? '';
    if (! in_array($field, array( 'excerpt', 'featuredImage' ), true)) {
        return true;
    }

    // Judge whether the field of the current post is set. / 表示中の投稿の項目が設定されているかを判定する
    $post_id = get_the_ID();
    $is_set  = false;
    if ($post_id) {
        if ('excerpt' === $field) {
            // Core generates an excerpt from the content when the trimmed excerpt is empty,
            // while has_excerpt() also returns true for a whitespace only excerpt.
            // Use trim() so that the judgement matches what core actually displays.
            // コアは trim した抜粋が空なら本文から抜粋を自動生成する一方、
            // has_excerpt() は空白だけの抜粋も「あり」と返す。
            // コアが実際に表示する内容と判定を一致させるため trim() で判定する
            $is_set = '' !== trim((string) get_post_field('post_excerpt', $post_id, 'raw'));
        } else {
            // has_post_thumbnail() also returns true for an ID of a missing attachment,
            // so make sure that the image can actually be retrieved.
            // has_post_thumbnail() は存在しない添付の ID でも true を返すため、
            // 画像を実際に取得できることまで確かめる
            $is_set = has_post_thumbnail($post_id)
                && false !== wp_get_attachment_image_src(get_post_thumbnail_id($post_id));
        }
    }

    return $is_set;
}

/**
 * Check period condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_period($values)
{
    $setting = $values['periodDisplaySetting'] ?? 'none';
    if ($setting === 'none') {
        return true;
    }

    $method = $values['periodSpecificationMethod'] ?? 'direct';
    $value = $values['periodDisplayValue'] ?? '';
    $refer_field = $values['periodReferCustomField'] ?? '';

    $checkers = [
        'deadline' => 'vk_dynamic_if_block_check_deadline',
        'startline' => 'vk_dynamic_if_block_check_startline',
        'daysSincePublic' => 'vk_dynamic_if_block_check_days_since_public'
    ];

    return isset($checkers[$setting])
        ? $checkers[$setting]($method, $value, $refer_field)
        : true;
}

/**
 * Check deadline condition.
 *
 * @param string $method      Specification method.
 * @param string $value       Deadline value.
 * @param string $refer_field Custom field name.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_deadline($method, $value, $refer_field)
{
    if ($method === 'direct') {
        if ($value === date('Y-m-d', strtotime($value))) {
            $value .= ' 23:59';
        }
        if ($value !== date('Y-m-d H:i', strtotime($value))) {
            $value = date('Y-m-d H:i', strtotime($value));
        }
        return $value > current_time('Y-m-d H:i');
    }

    if ($method === 'referCustomField' && !empty($refer_field)) {
        $refer_value = get_post_meta(get_the_ID(), $refer_field, true);
        $formats = ['Y-m-d', 'Y-m-d H:i', 'Y-m-d H:i:s'];

        foreach ($formats as $format) {
            if (DateTime::createFromFormat($format, $refer_value)) {
                if ($format === 'Y-m-d') {
                    $refer_value .= ' 23:59:59';
                } elseif ($format === 'Y-m-d H:i') {
                    $refer_value .= ':59';
                }
                return $refer_value > current_time('Y-m-d H:i:s');
            }
        }
    }
    return true;
}

/**
 * Check startline condition.
 *
 * @param string $method      Specification method.
 * @param string $value       Startline value.
 * @param string $refer_field Custom field name.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_startline($method, $value, $refer_field)
{
    if ($method === 'direct') {
        if ($value === date('Y-m-d', strtotime($value))) {
            $value .= ' 00:00';
        }
        if ($value !== date('Y-m-d H:i', strtotime($value))) {
            $value = date('Y-m-d H:i', strtotime($value));
        }
        return $value <= current_time('Y-m-d H:i');
    }

    if ($method === 'referCustomField' && !empty($refer_field)) {
        $refer_value = get_post_meta(get_the_ID(), $refer_field, true);
        $formats = ['Y-m-d', 'Y-m-d H:i', 'Y-m-d H:i:s'];

        foreach ($formats as $format) {
            if (DateTime::createFromFormat($format, $refer_value)) {
                if ($format === 'Y-m-d') {
                    $refer_value .= ' 00:00:00';
                } elseif ($format === 'Y-m-d H:i') {
                    $refer_value .= ':00';
                }
                return $refer_value <= current_time('Y-m-d H:i:s');
            }
        }
    }
    return true;
}

/**
 * Check days since public condition.
 *
 * @param string $method      Specification method.
 * @param string $value       Days value.
 * @param string $refer_field Custom field name.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_days_since_public($method, $value, $refer_field)
{
    if ($method === 'direct') {
        $days = (int)$value;
        $publish_date = get_post_time('U', true, get_the_ID());
        // $publish_date is a UTC Unix timestamp, so compare it with time(). current_time('timestamp') adds the site's UTC offset and shifts the result.
        // $publish_date は UTC の UNIX 秒なので、同じ基準の time() で比べる。current_time('timestamp') はサイトの時差を足すため、結果がずれる。
        return time() < $publish_date
            + ($days * 86400);
    }

    if ($method === 'referCustomField' && !empty($refer_field)) {
        $refer_value = get_post_meta(get_the_ID(), $refer_field, true);
        if (is_numeric($refer_value)) {
            $days = (int)$refer_value;
            $publish_date = get_post_time('U', true, get_the_ID());
            // Use the same UTC comparison for the custom field value.
            // カスタムフィールドの値も同じ UTC 基準で比べる。
            return time() < $publish_date
                + ($days * 86400);
        }
    }
    return true;
}

/**
 * Check login user condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_login_user($values)
{
    return !($values['showOnlyLoginUser'] ?? false)
        || is_user_logged_in();
}

/**
 * Check device type condition.
 *
 * 'showOnlyMobileDevice' can hold one of the following values.
 * - true (boolean) or 'mobileOnly' (string): Mobile Devices Only (compatible with the old toggle ON).
 * - 'pcOnly' (string): PC Only (newly added option).
 * - anything else (false, unset, 'none', empty string, etc.): No restriction (always display; compatible with the old toggle OFF / unset).
 *
 * Automatically converting old data saved with the boolean toggle to "PC Only" risks
 * unintentionally hiding content on mobile devices, so legacy false/unset values are
 * always treated as "No restriction" (never auto-converted to pcOnly).
 *
 * 'showOnlyMobileDevice' は次の値を取り得る。
 * - true（真偽値）または 'mobileOnly'（文字列）: モバイル端末のみ表示（旧トグルONと互換）
 * - 'pcOnly'（文字列）                        : PC表示のみ（新規追加の選択肢）
 * - 上記以外（false・未設定・'none'・空文字など）: 指定なし（常に表示。旧トグルOFF・未設定と互換）
 *
 * 旧仕様（真偽値のトグル）で保存された既存データを「PC表示のみ」へ
 * 自動変換すると、意図せずモバイル端末で非表示になる事故につながるため、
 * 旧 false・未設定の値は必ず「指定なし」として扱う（自動的に pcOnly にはしない）。
 *
 * This function reads 'showOnlyMobileDevice' directly from the given array. It works
 * whether the caller passes the new-format $condition['values'] or the legacy
 * $attributes array as a whole, as long as 'showOnlyMobileDevice' is a top-level key.
 *
 * この関数は渡された配列から直接 'showOnlyMobileDevice' を読み取る。
 * 新形式の $condition['values'] を渡しても、旧形式の $attributes 全体を
 * 渡しても、そのキーが直下にあれば同様に動作する。
 *
 * @param array $values Array containing the 'showOnlyMobileDevice' key (either $condition['values'] or the whole $attributes array). / 'showOnlyMobileDevice' キーを含む配列（$condition['values'] または $attributes 全体のいずれか）。
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_mobile_device($values)
{
    $device_type = $values['showOnlyMobileDevice'] ?? false;

    if (true === $device_type || 'mobileOnly' === $device_type) {
        return wp_is_mobile();
    }

    if ('pcOnly' === $device_type) {
        return !wp_is_mobile();
    }

    // false, unset, 'none', empty string, etc. mean "No restriction" and should always display.
    // false・未設定・'none'・空文字などは「指定なし」として常に表示する
    return true;
}

/*
 * Check taxonomy condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_taxonomy($values)
{
    $taxonomy = $values['taxonomy'] ?? '';
    $term_ids = $values['termIds'] ?? [];

    // タクソノミーが設定されていない場合は常にtrue
    if (empty($taxonomy) || $taxonomy === 'none') {
        return true;
    }

    // タクソノミーが選択されているがタームが選択されていない場合（制限なし）
    if (empty($term_ids)) {
        // 現在のページがそのタクソノミーに関連しているかチェック
        $current_terms = [];

        // タクソノミーアーカイブページの場合
        if (is_tax($taxonomy)) {
            $current_term = get_queried_object();
            if ($current_term && isset($current_term->term_id) && $current_term->taxonomy === $taxonomy) {
                $current_terms = [$current_term->term_id];
            }
        } elseif (is_category() && $taxonomy === 'category') {
            // カテゴリーアーカイブページの場合
            $current_term = get_queried_object();
            if ($current_term && isset($current_term->term_id)) {
                $current_terms = [$current_term->term_id];
            }
        } elseif (is_tag() && $taxonomy === 'post_tag') {
            // タグアーカイブページの場合
            $current_term = get_queried_object();
            if ($current_term && isset($current_term->term_id)) {
                $current_terms = [$current_term->term_id];
            }
        } elseif (is_tax()) {
            // その他のタクソノミーアーカイブページの場合
            $current_term = get_queried_object();
            if ($current_term && isset($current_term->term_id) && $current_term->taxonomy === $taxonomy) {
                $current_terms = [$current_term->term_id];
            }
        } elseif (is_single() || is_singular()) {
            // 投稿ページの場合（アーカイブページでない場合のみ）
            $post_id = get_the_ID();
            if ($post_id) {
                $current_terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
                if (is_wp_error($current_terms)) {
                    $current_terms = [];
                }
            }
        }

        $result = !empty($current_terms);

        return $result;
    }

    // 現在のページのコンテキストを判定
    $current_terms = [];

    // タクソノミーアーカイブページの場合（優先度を高くする）
    if (is_tax($taxonomy)) {
        $current_term = get_queried_object();
        if ($current_term && isset($current_term->term_id) && $current_term->taxonomy === $taxonomy) {
            $current_terms = [$current_term->term_id];
        }
    } elseif (is_category() && $taxonomy === 'category') {
        // カテゴリーアーカイブページの場合
        $current_term = get_queried_object();
        if ($current_term && isset($current_term->term_id)) {
            $current_terms = [$current_term->term_id];
        }
    } elseif (is_tag() && $taxonomy === 'post_tag') {
        // タグアーカイブページの場合
        $current_term = get_queried_object();
        if ($current_term && isset($current_term->term_id)) {
            $current_terms = [$current_term->term_id];
        }
    } elseif (is_tax()) {
        // その他のタクソノミーアーカイブページの場合
        $current_term = get_queried_object();
        if ($current_term && isset($current_term->term_id) && $current_term->taxonomy === $taxonomy) {
            $current_terms = [$current_term->term_id];
        }
    } elseif (is_single() || is_singular()) {
        // 投稿ページの場合（アーカイブページでない場合のみ）
        $post_id = get_the_ID();
        if ($post_id) {
            $current_terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
            if (is_wp_error($current_terms)) {
                $current_terms = [];
            }
        }
    }

    $intersection = array_intersect($current_terms, $term_ids);
    $result = !empty($intersection);

    return $result;
}

/**
 * Check page hierarchy condition.
 *
 * @param array $values Condition values.
 *
 * @return bool Evaluation result.
 */
function vk_dynamic_if_block_check_page_hierarchy($values)
{
    $hierarchy_type = $values['pageHierarchyType'] ?? '';
    if (empty($hierarchy_type) || $hierarchy_type === 'none') {
        return true;
    }

    // 固定ページ以外では常にtrueを返す
    if (!is_page()) {
        return true;
    }

    $current_page_id = get_the_ID();
    if (!$current_page_id) {
        return true;
    }

    // ページ階層の条件
    switch ($hierarchy_type) {
        case 'has_parent':
            $parent_id = wp_get_post_parent_id($current_page_id);
            $result = $parent_id > 0;
            return $result;

        case 'has_children':
            $children = get_pages(
                [
                    'parent' => $current_page_id,
                    'number' => 1,
                    'post_type' => 'page',
                    'post_status' => 'publish'
                ]
            );
            $result = !empty($children);
            return $result;

        default:
            return true;
    }
}

/**
 * Register dynamic block.
 *
 * @return void
 */
function vk_dynamic_if_block_register_dynamic()
{
    register_block_type(
        __DIR__ . '/block.json',
        ['render_callback' => 'vk_dynamic_if_block_render']
    );
}
add_action('init', 'vk_dynamic_if_block_register_dynamic');

/**
 * Get page select options for frontend.
 *
 * @return array Page select options.
 */
function vk_dynamic_if_block_get_page_select_options()
{
    $pages = get_pages([
        'post_status' => 'publish',
        'number' => 100, // 最大100ページまで
        'sort_column' => 'menu_order',
        'sort_order' => 'ASC'
    ]);

    $options = [];
    foreach ($pages as $page) {
        $options[] = [
            'value' => $page->ID,
            'label' => $page->post_title
        ];
    }

    return $options;
}

/**
 * Check whether the block editor reads the inner blocks template from the block type settings.
 *
 * WordPress 7.2 (Gutenberg 23.8.0) deprecated passing a template to InnerBlocks, and reads the
 * template declared in the block type settings instead. Older editors ignore the block type
 * setting, so judging them as supported would insert the block without its child blocks and
 * without any error. Only versions known to include the change are therefore treated as
 * supported, and anything else only leaves the deprecation warning.
 *
 * Without the Gutenberg plugin, the WordPress version is judged as follows:
 * - Before 7.2: unsupported.
 * - 7.2 (including 7.2.x): supported for the final release and release candidates (RC + number),
 *   because no features are added after the first release candidate. Alpha, beta and unknown
 *   suffixes are unsupported, because a build made before the change was merged cannot be told
 *   apart from one made after it.
 * - 7.3 or later: supported even for pre-releases, because they include what 7.2 added.
 *
 * WordPress 7.2（Gutenberg 23.8.0）で InnerBlocks に template を渡す書き方が非推奨になり、
 * ブロックの設定で宣言した template が読まれるようになった。古いエディタはブロックの設定の
 * template を読まないため、対応と誤判定するとエラーも出ずに子ブロックが並ばなくなる。
 * そのため変更が入っていると確認できるバージョンだけを対応とし、それ以外は未対応として扱う
 * （未対応と誤判定しても警告が残るだけで済む）。
 *
 * Gutenberg プラグインが無いときは、WordPress のバージョンで次のように判定する。
 * - 7.2 より前: 未対応。
 * - 7.2（7.2.x を含む）: 正式版とリリース候補（RC + 数字）は対応。最初のリリース候補より後に
 *   機能は追加されないため。alpha・beta・未知の接尾辞は、変更が取り込まれる前に作られたビルドと
 *   後に作られたビルドを見分けられないため未対応。
 * - 7.3 以降: 7.2 で入った変更を含むため、プレリリースでも対応。
 *
 * @param string $wp_version        WordPress version, such as '7.2' or '7.2-RC2'. / WordPress のバージョン（'7.2' や '7.2-RC2' など）。
 * @param string $gutenberg_version Version of the Gutenberg plugin, or an empty string when the plugin is not active. / Gutenberg プラグインのバージョン。プラグインが有効でなければ空文字。
 *
 * @return bool True when the block type template is supported. / ブロックの設定の template に対応していれば true。
 */
function vk_dynamic_if_block_is_block_type_template_supported($wp_version, $gutenberg_version)
{
    if (! is_string($wp_version) || ! is_string($gutenberg_version)) {
        return false;
    }

    // With the Gutenberg plugin active, the editor comes from the plugin, so judge by its version
    // (WordPress 7.2 with an older Gutenberg plugin does not read the block type template).
    // Gutenberg プラグインが有効なときはエディタがプラグイン側のものになるため、そのバージョンで判定する
    // （WordPress 7.2 でも Gutenberg プラグインが古ければ、ブロックの設定の template は読まれない）
    if ('' !== $gutenberg_version) {
        return version_compare($gutenberg_version, '23.8.0', '>=');
    }

    // Split the version into major, minor and the suffix after '-' (such as 'RC2').
    // An unexpected format is treated as unsupported.
    // メジャー・マイナーと「-」以降の接尾辞（'RC2' など）に分ける。想定外の形は未対応として扱う
    if (! preg_match('/^(\d+)\.(\d+)(?:\.\d+)*(?:-(.+))?$/', $wp_version, $matches)) {
        return false;
    }

    // Compare major and minor as integers, not with version_compare(), which is affected by the
    // number of parts (it judges '7.2.0' as higher than '7.2').
    // version_compare() は桁数の違いに影響される（'7.2.0' を '7.2' より大きいと判定する）ため、
    // メジャー・マイナーを整数で比べる
    $major  = (int) $matches[1];
    $minor  = (int) $matches[2];
    $suffix = isset($matches[3]) ? $matches[3] : '';

    // Before 7.2. / 7.2 より前
    if ($major < 7 || ( 7 === $major && $minor < 2 )) {
        return false;
    }

    // 7.3 or later, including pre-releases. / 7.3 以降（プレリリースを含む）
    if (7 < $major || 2 < $minor) {
        return true;
    }

    // 7.2: only the final release and release candidates (RC + number).
    // 7.2: 正式版とリリース候補（RC + 数字）だけを対応とする
    return '' === $suffix || 1 === preg_match('/^RC\d+$/i', $suffix);
}

/**
 * Prepare language choices, caching valid lists for three hours and failures for 15 minutes.
 * 有効な一覧を3時間、取得失敗を15分保存して、言語の選択肢を組み立てる。
 *
 * @return array Language labels and values. / 言語の表示名と値。
 */
function vk_dynamic_if_block_prepare_language_options() {
	$defaults = array(
		array( 'label' => __( 'Unspecified', 'vk-dynamic-if-block' ), 'value' => '' ),
		array( 'label' => 'English (United States)', 'value' => 'en_US' ),
	);
	$cache_key  = 'vk_dynamic_if_block_languages';
	$languages  = get_site_transient( $cache_key );
	$cache_miss = false === $languages;

	// Keep the unversioned endpoint so WordPress updates do not change the choices.
	// WordPressの更新による選択肢の変化を防ぐため、バージョン指定のない取得先を使う。
	if ( $cache_miss ) {
		$response = wp_remote_get( 'https://api.wordpress.org/translations/core/1.0/' );
		$languages = null;
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$body      = json_decode( wp_remote_retrieve_body( $response ), true );
			$languages = is_array( $body ) && isset( $body['translations'] ) ? $body['translations'] : null;
		}
	}

	// Validate both cached values and API responses before building any choices.
	// 壊れた保存値や応答でエラーにならないよう、選択肢を追加する前に全項目を検証する。
	$options = null;
	if ( is_array( $languages ) ) {
		$options = $defaults;
		foreach ( $languages as $language ) {
			if (
				! is_array( $language ) || ! isset( $language['native_name'], $language['language'] )
				|| ! is_string( $language['native_name'] ) || ! is_string( $language['language'] )
			) {
				$options = null;
				break;
			}
			$options[] = array( 'label' => $language['native_name'], 'value' => $language['language'] );
		}
	}

	// Cache failures briefly so blocked requests do not delay every editor load.
	// 外部へ通信できない環境で毎回エディタが待たされないよう、失敗も短時間保存する。
	if ( $cache_miss ) {
		if ( null === $options ) {
			set_site_transient( $cache_key, array(), 15 * MINUTE_IN_SECONDS );
		} else {
			set_site_transient( $cache_key, $languages, 3 * HOUR_IN_SECONDS );
		}
	}
	return null === $options ? $defaults : $options;
}

/**
 * Set localize script data. / エディタのスクリプトに渡すデータを設定する。
 *
 * @return void
 */
function vk_dynamic_if_block_set_localize_script()
{
    // 投稿タイプオプション
    $post_types = array_merge(
        ['post', 'page'],
        get_post_types(
            ['public' => true, 'show_ui' => true, '_builtin' => false],
            'names'
        )
    );
    $post_type_options = [
        ['label' => __('No restriction', 'vk-dynamic-if-block'), 'value' => 'none']
    ];
    foreach ($post_types as $type) {
        $obj = get_post_type_object($type);
        $post_type_options[] = [
            'label' => $obj->labels->singular_name,
            'value' => $obj->name
        ];
    }

    // 言語オプション
    $language_options = vk_dynamic_if_block_prepare_language_options();

    // ユーザーオプション
	$user_options = [
		['label' => __('Unspecified', 'vk-dynamic-if-block'), 'value' => 0]
	];
	$cache_key = 'vk_dynamic_if_block_post_authors';

	$authors = get_transient( $cache_key );

	if ( $authors === false ) {
		global $wpdb;

		$author_ids = $wpdb->get_col("
			SELECT DISTINCT post_author
			FROM {$wpdb->posts}
			WHERE post_status = 'publish'
		");

		$authors = empty($author_ids) ? [] : get_users([
			'include' => $author_ids,
			'fields'  => [ 'ID', 'display_name' ],
			'orderby' => 'include',
		]);

		set_transient( $cache_key, $authors, 10 * MINUTE_IN_SECONDS );
	}

	foreach ($authors as $author) {
		$user_options[] = [
			'label' => $author->display_name,
			'value' => $author->ID,
		];
	}

    // タクソノミーオプション（実際に使用されているもののみ）
    $taxonomy_options = [];

    // 公開されている投稿タイプを取得
    $public_post_types = get_post_types(['public' => true], 'names');

    // 各投稿タイプに関連付けられたタクソノミーを取得
    $used_taxonomies = [];
    foreach ($public_post_types as $post_type) {
        $taxonomies = get_object_taxonomies($post_type, 'names');
        $used_taxonomies = array_merge($used_taxonomies, $taxonomies);
    }

    // 重複を除去
    $used_taxonomies = array_unique($used_taxonomies);

    // 実際にタームが存在するタクソノミーのみフィルタリング
    foreach ($used_taxonomies as $taxonomy_name) {
        // post_formatは除外
        if ($taxonomy_name === 'post_format') {
            continue;
        }

        // タームが存在するかチェック
        $terms = get_terms([
            'taxonomy' => $taxonomy_name,
            'hide_empty' => false,
            'number' => 1, // 1つだけ取得して存在確認
        ]);

        if (!is_wp_error($terms) && !empty($terms)) {
            $taxonomy_obj = get_taxonomy($taxonomy_name);
            if ($taxonomy_obj) {
                $taxonomy_options[] = [
                    'label' => $taxonomy_obj->labels->singular_name,
                    'value' => $taxonomy_name
                ];
            }
        }
    }

    // タームオプション（タクソノミー別）
    $term_options = [];
    foreach ($taxonomy_options as $taxonomy_option) {
        $taxonomy_name = $taxonomy_option['value'];
        $terms = get_terms([
            'taxonomy' => $taxonomy_name,
            'hide_empty' => false,
        ]);

        if (!is_wp_error($terms)) {
            $term_options[$taxonomy_name] = [];
            foreach ($terms as $term) {
                $term_options[$taxonomy_name][] = [
                    'label' => $term->name,
                    'value' => $term->term_id
                ];
            }
        }
    }

    // ページ選択オプション
    $page_options = vk_dynamic_if_block_get_page_select_options();

    // Whether the editor reads the inner blocks template from the block type settings.
    // 子ブロックの初期配置（template）をエディタがブロックの設定から読むか
    global $wp_version;
    $is_block_type_template_supported = vk_dynamic_if_block_is_block_type_template_supported(
        is_string($wp_version) ? $wp_version : '',
        defined('GUTENBERG_VERSION') ? (string) GUTENBERG_VERSION : ''
    );

    wp_localize_script(
        'vk-dynamic-if-block',
        'vkDynamicIfBlockLocalizeData',
        [
            'postTypeSelectOptions' => $post_type_options,
            'languageSelectOptions' => $language_options,
            'userRoles' => wp_roles()->get_names(),
            'userSelectOptions' => $user_options,
            'currentSiteLanguage' => get_locale(),
            'taxonomySelectOptions' => $taxonomy_options,
            'termSelectOptions' => $term_options,
            'pageSelectOptions' => $page_options,
            // wp_localize_script() turns this boolean into '1' or '', and src/index.js compares it with '1'.
            // wp_localize_script() でこの真偽値は '1' か '' になり、src/index.js は '1' と比べて判定する
            'isBlockTypeTemplateSupported' => $is_block_type_template_supported,
        ]
    );
}
add_action('enqueue_block_editor_assets', 'vk_dynamic_if_block_set_localize_script');

/**
 * Extract content without else block.
 *
 * @param string      $content Block content. / ブロックの中身。
 * @param string|null $else_marker Owned else marker, or null for legacy lookup. / 所属する else の目印。null は旧検索。
 * @return string Content without else block. / else を除いた本文。
 */
function vk_dynamic_if_block_extract_content_without_else($content, $else_marker = null)
{
    // A supplied marker identifies only the owned else. / 指定された目印で所属する else だけを識別する。
    if (null !== $else_marker) {
        $else_pos = '' === $else_marker ? false : strpos($content, $else_marker);
        return false === $else_pos ? $content : substr($content, 0, $else_pos);
    }

    // elseブロックの開始タグを検索（より柔軟な検索）
    $else_patterns = [
        '<div class="vk-dynamic-if-else-block',
        '<div class="wp-block-vk-blocks-dynamic-if-else',
        '<!-- wp:vk-blocks/dynamic-if-else',
        '<div class="vk-dynamic-if-else-block__label',
        'vk-dynamic-if-else-block'
    ];

    $else_pos = false;
    foreach ($else_patterns as $pattern) {
        $pos = strpos($content, $pattern);
        if ($pos !== false) {
            $else_pos = $pos;
            break;
        }
    }

    if ($else_pos === false) {
        // elseブロックがない場合は元のコンテンツをそのまま返す
        return $content;
    }

    // elseブロックの開始位置までを切り出し
    $result = substr($content, 0, $else_pos);


    return $result;
}

/**
 * Extract else block content only.
 *
 * @param string      $content Block content. / ブロックの中身。
 * @param string|null $else_marker Owned else marker, or null for legacy lookup. / 所属する else の目印。null は旧検索。
 * @return string Else block content only. / else の本文。
 */
function vk_dynamic_if_block_extract_else_content($content, $else_marker = null)
{
    // A supplied marker identifies only the owned else. / 指定された目印で所属する else だけを識別する。
    if (null !== $else_marker) {
        $else_pos = '' === $else_marker ? false : strpos($content, $else_marker);
        return false === $else_pos ? '' : substr($content, $else_pos);
    }

    // elseブロックの開始タグを検索（より柔軟な検索）
    $else_patterns = [
        '<div class="vk-dynamic-if-else-block',
        '<div class="wp-block-vk-blocks-dynamic-if-else',
        '<!-- wp:vk-blocks/dynamic-if-else',
        '<div class="vk-dynamic-if-else-block__label',
        'vk-dynamic-if-else-block'
    ];

    $else_pos = false;
    foreach ($else_patterns as $pattern) {
        $pos = strpos($content, $pattern);
        if ($pos !== false) {
            $else_pos = $pos;
            break;
        }
    }

    if ($else_pos === false) {
        // elseブロックがない場合は空文字を返す
        return '';
    }

    // elseブロックの開始位置から、ラベル部分を除いたコンテンツ部分を検索
    $content_start_patterns = [
        '<div class="vk-dynamic-if-else-block__content">',
        '<div class="vk-dynamic-if-else-block__content"',
        '<div class="wp-block-vk-blocks-dynamic-if-else__content">',
        '<div class="wp-block-vk-blocks-dynamic-if-else__content"'
    ];

    $content_start_pos = false;
    foreach ($content_start_patterns as $pattern) {
        $pos = strpos($content, $pattern, $else_pos);
        if ($pos !== false) {
            $content_start_pos = $pos;
            break;
        }
    }

    // elseブロックの開始位置から親ブロックの終了位置まで全て取得
    $parent_end_patterns = [
        '</div><!-- /wp:vk-blocks/dynamic-if -->',
        '<!-- /wp:vk-blocks/dynamic-if -->'
    ];

    $parent_end_pos = false;
    foreach ($parent_end_patterns as $pattern) {
        $pos = strpos($content, $pattern, $else_pos);
        if ($pos !== false) {
            $parent_end_pos = $pos;
            break;
        }
    }

    if ($parent_end_pos === false) {
        // 親ブロックの終了タグが見つからない場合は、elseブロックの開始位置から最後まで
        $result = substr($content, $else_pos);
    } else {
        // elseブロックの開始位置から親ブロックの終了位置までを切り出し
        $result = substr($content, $else_pos, $parent_end_pos - $else_pos);
    }

    // 通常ブロック（フロントエンド表示形式）ではHTMLタグを保持
    return $result;
}
