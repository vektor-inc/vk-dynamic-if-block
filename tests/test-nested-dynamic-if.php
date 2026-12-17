<?php
/**
 * Nested Dynamic If rendering tests. / 入れ子の Dynamic If の描画テスト。
 *
 * @package vektor-inc/vk-dynamic-if-block
 */

/**
 * Verify saved nested branches and output compatibility. / 保存済みの入れ子の分岐と出力互換を確認する。
 */
class VkDynamicIfBlockNestedRenderTest extends WP_UnitTestCase {

	/**
	 * Build saved markup without invoking the renderer. / 描画せずに保存形式を組み立てる。
	 *
	 * @param array  $attributes Block attributes. / ブロック属性。
	 * @param string $main Main markup. / 本文。
	 * @param string $else Else markup, or null. / else の本文。null は else なし。
	 * @param string $class_name Else wrapper class. / else の外枠クラス。
	 * @return string Saved markup. / 保存形式。
	 */
	private function build_saved_block( $attributes, $main, $else = null, $class_name = 'vk-dynamic-if-else-block' ) {
		if ( null !== $else ) {
			$main .= '<!-- wp:vk-blocks/dynamic-if-else --><div class="' . $class_name . '"><div class="' . $class_name . '__content">' . $else . '</div></div><!-- /wp:vk-blocks/dynamic-if-else -->';
		}
		return '<!-- wp:vk-blocks/dynamic-if ' . wp_json_encode( $attributes ) . ' -->' . $main . '<!-- /wp:vk-blocks/dynamic-if -->';
	}

	/**
	 * Build attributes for a matching or nonmatching condition. / 条件の成立・不成立に対応する属性を作る。
	 *
	 * @param bool   $matches Whether the condition matches. / 条件が成立するか。
	 * @param string $mode Attribute format. / 属性の形式。
	 * @return array Block attributes. / ブロック属性。
	 */
	private function build_attributes( $matches, $mode = 'conditions' ) {
		$page_type = $matches ? 'is_single' : 'is_page';
		$condition = array( 'type' => 'pageType', 'values' => array( 'ifPageType' => $page_type ) );
		if ( 'legacy' === $mode ) {
			return array( 'ifPageType' => $page_type );
		}
		if ( 'groups' === $mode ) {
			return array( 'conditions' => array(), 'groups' => array( array( 'conditions' => array( $condition ) ) ) );
		}
		if ( 'none' === $mode ) {
			return array( 'conditions' => array(), 'groups' => array() );
		}
		if ( 'request' === $mode ) {
			return array( 'conditions' => array( array( 'type' => 'language', 'values' => array( 'ifLanguage' => $matches ? get_locale() : 'zz_ZZ' ) ) ) );
		}
		return array( 'conditions' => array( $condition ) );
	}

	/**
	 * Build a saved Custom HTML block. / Custom HTML ブロックの保存形式を組み立てる。
	 *
	 * @param string $html Block HTML. / ブロックの HTML。
	 * @return string Saved markup. / 保存形式。
	 */
	private function build_saved_html_block( $html ) {
		return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
	}

	/**
	 * Set or remove the request start time. / リクエストの開始時刻を設定・削除する。
	 *
	 * @param float|null $request_time Start time, or null to remove it. / 開始時刻。null は削除。
	 */
	private function set_request_time( $request_time ) {
		if ( null === $request_time ) {
			unset( $_SERVER['REQUEST_TIME_FLOAT'] );
		} else {
			$_SERVER['REQUEST_TIME_FLOAT'] = $request_time;
		}
	}

	/**
	 * Render all two-level condition/else combinations twice. / 2段の条件・else の全組み合わせを2回描画する。
	 *
	 * @dataProvider provide_nested_combinations
	 * @param bool   $outer_matches Outer condition. / 外側の条件。
	 * @param bool   $inner_matches Inner condition. / 内側の条件。
	 * @param bool   $outer_else Outer else presence. / 外側の else の有無。
	 * @param bool   $inner_else Inner else presence. / 内側の else の有無。
	 * @param string $outer_mode Outer attribute format. / 外側の属性形式。
	 * @param string $inner_mode Inner attribute format. / 内側の属性形式。
	 */
	public function test_vk_dynamic_if_block_render_nested( $outer_matches, $inner_matches, $outer_else, $inner_else, $outer_mode, $inner_mode ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$inner = $this->build_saved_block( $this->build_attributes( $inner_matches, $inner_mode ), '<p>inner-main</p>', $inner_else ? '<p>inner-else</p>' : null );
		$markup = $this->build_saved_block( $this->build_attributes( $outer_matches, $outer_mode ), '<p>outer-before</p>' . $inner . '<p>outer-after</p>', $outer_else ? '<p>outer-else</p>' : null );
		$inner_output = $inner_matches ? '<p>inner-main</p>' : ( $inner_else ? '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>inner-else</p></div></div>' : '' );
		$expected = $outer_matches ? '<p>outer-before</p>' . $inner_output . '<p>outer-after</p>' : ( $outer_else ? '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>outer-else</p></div></div>' : '' );
		$this->assertSame( $expected, do_blocks( $markup ) );
		$this->assertSame( $expected, do_blocks( $markup ), '同じページの2回目の描画' );
	}

	/**
	 * Supply condition and else combinations. / 条件と else の組み合わせを返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_nested_combinations() {
		$cases = array();
		foreach ( array( 'conditions', 'legacy', 'request' ) as $outer_mode ) {
			foreach ( array( 'conditions', 'legacy', 'request' ) as $inner_mode ) {
				foreach ( array( true, false ) as $outer_matches ) {
					foreach ( array( true, false ) as $inner_matches ) {
						foreach ( array( true, false ) as $outer_else ) {
							foreach ( array( true, false ) as $inner_else ) {
								$name = sprintf( '%s/%s 外側条件%d 内側条件%d 外側else%d 内側else%d', $outer_mode, $inner_mode, $outer_matches, $inner_matches, $outer_else, $inner_else );
								$cases[ $name ] = array( $outer_matches, $inner_matches, $outer_else, $inner_else, $outer_mode, $inner_mode );
							}
						}
					}
				}
			}
		}
		return $cases;
	}

	/**
	 * Render nested choices across separate block trees. / 別ツリーを経由した入れ子の表示判定を確認する。
	 *
	 * @dataProvider provide_separate_tree_combinations
	 * @param string $route Rendering route. / 描画経路。
	 * @param bool   $outer_matches Outer condition. / 外側の条件。
	 * @param bool   $inner_matches Inner condition. / 内側の条件。
	 * @param bool   $outer_else Outer else presence. / 外側の else の有無。
	 * @param bool   $inner_else Inner else presence. / 内側の else の有無。
	 */
	public function test_vk_dynamic_if_block_render_separate_trees( $route, $outer_matches, $inner_matches, $outer_else, $inner_else ) {
		$inner = $this->build_saved_block( $this->build_attributes( $inner_matches ), '<p>inner-main</p>', $inner_else ? '<p>inner-else</p>' : null );
		$post_id = self::factory()->post->create( array( 'post_content' => $inner ) );
		$this->go_to( get_permalink( $post_id ) );
		$original_post = $GLOBALS['post'];
		$GLOBALS['post'] = get_post( $post_id );

		// Use the core routes and an independent do_blocks callback. / コアの経路と独立した do_blocks のコールバックを使う。
		$pattern_id = self::factory()->post->create( array( 'post_type' => 'wp_block', 'post_content' => $inner ) );
		$routes = array(
			'query'        => '<!-- wp:query {"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template -->' . $inner . '<!-- /wp:post-template --></div><!-- /wp:query -->',
			'post-content' => '<!-- wp:post-content /-->',
			'block'        => '<!-- wp:block {"ref":' . $pattern_id . '} /-->',
			'do-blocks'    => '<!-- wp:vk-tests/separate-tree /-->',
		);
		register_block_type( 'vk-tests/separate-tree', array( 'render_callback' => static function () use ( $inner ) {
			return do_blocks( $inner );
		} ) );
		try {
			$inner_expected = $inner_matches ? '<p>inner-main</p>' : ( $inner_else ? '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>inner-else</p></div></div>' : '' );
			$route_output = do_blocks( $routes[ $route ] );
			if ( '' !== $inner_expected ) {
				$this->assertStringContainsString( $inner_expected, $route_output, '経路単独の入れ子の表示判定' );
			} else {
				$this->assertSame( '', trim( wp_strip_all_tags( $route_output ) ), '経路単独の空の表示結果' );
			}
			$this->assertStringNotContainsString( $inner_matches ? '<p>inner-else</p>' : '<p>inner-main</p>', $route_output );
			$markup = $this->build_saved_block( $this->build_attributes( $outer_matches ), '<p>outer-before</p>' . $routes[ $route ] . '<p>outer-after</p>', $outer_else ? '<p>outer-else</p>' : null );
			$expected = $outer_matches ? '<p>outer-before</p>' . $route_output . '<p>outer-after</p>' : ( $outer_else ? '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>outer-else</p></div></div>' : '' );
			$this->assertSame( $expected, do_blocks( $markup ), '別ツリーを経由した表示判定' );
			$this->assertSame( $expected, do_blocks( $markup ), '別ツリーを経由した2回目の表示判定' );
		} finally {
			unregister_block_type( 'vk-tests/separate-tree' );
			$GLOBALS['post'] = $original_post;
		}
	}

	/**
	 * Supply separate-tree rendering combinations. / 別ツリーの描画経路と条件の組み合わせを返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_separate_tree_combinations() {
		$cases = array();
		foreach ( array( 'query', 'post-content', 'block', 'do-blocks' ) as $route ) {
			foreach ( array( true, false ) as $outer_matches ) {
				foreach ( array( true, false ) as $inner_matches ) {
					foreach ( array( true, false ) as $outer_else ) {
						foreach ( array( true, false ) as $inner_else ) {
							$name = sprintf( '%s 外側条件%d 内側条件%d 外側else%d 内側else%d', $route, $outer_matches, $inner_matches, $outer_else, $inner_else );
							$cases[ $name ] = array( $route, $outer_matches, $inner_matches, $outer_else, $inner_else );
						}
					}
				}
			}
		}
		return $cases;
	}

	/**
	 * Compare else positions across render routes. / 描画経路ごとの else の位置を旧検索と比較する。
	 *
	 * @dataProvider provide_else_render_routes
	 * @param string $route Rendering route. / 描画経路。
	 * @param bool   $matches Condition result. / 条件の成立・不成立。
	 * @param string $mode Attribute format. / 属性形式。
	 */
	public function test_vk_dynamic_if_block_render_else_routes( $route, $matches, $mode ) {
		// Prepare the core routes with the same saved else. / 同じ保存済み else でコアの描画経路を用意する。
		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );
		$original_post = $GLOBALS['post'];
		$original_counters = array();
		foreach ( array( 'comment_alt', 'comment_thread_alt', 'comment_depth' ) as $name ) {
			$original_counters[ $name ] = $GLOBALS[ $name ] ?? null;
		}
		$GLOBALS['post'] = get_post( $post_id );
		self::factory()->comment->create( array( 'comment_post_ID' => $post_id, 'comment_approved' => 1 ) );
		$else = '<!-- wp:vk-blocks/dynamic-if-else -->' . "\n" . '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div><!-- /wp:vk-blocks/dynamic-if-else -->';
		$group = '<!-- wp:group --><div class="wp-block-group">' . $else . '</div><!-- /wp:group -->';
		$pattern_id = self::factory()->post->create( array( 'post_type' => 'wp_block', 'post_content' => $group ) );
		$part_id = self::factory()->post->create( array( 'post_type' => 'wp_template_part', 'post_status' => 'publish', 'post_name' => 'vk-test-else', 'post_content' => $group ) );
		wp_set_object_terms( $part_id, get_stylesheet(), 'wp_theme' );
		register_block_pattern( 'vk-tests/else-route', array( 'title' => 'Else position', 'content' => $group ) );
		register_block_type( 'vk-tests/else-route', array( 'render_callback' => static function () use ( $group ) {
			return do_blocks( $group );
		} ) );
		register_block_type( 'vk-tests/else-instance', array( 'render_callback' => static function () use ( $group ) {
			$blocks = parse_blocks( $group );
			return ( new WP_Block( $blocks[0] ) )->render();
		} ) );
		$routes = array(
			'block' => '<!-- wp:block {"ref":' . $pattern_id . '} /-->',
			'query' => '<!-- wp:query {"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template -->' . $group . '<!-- /wp:post-template --></div><!-- /wp:query -->',
			'comments' => '<!-- wp:comments --><div class="wp-block-comments"><!-- wp:comment-template -->' . $group . '<!-- /wp:comment-template --></div><!-- /wp:comments -->',
			'template-part' => '<!-- wp:template-part {"slug":"vk-test-else","theme":' . wp_json_encode( get_stylesheet() ) . '} /-->',
			'pattern' => '<!-- wp:pattern {"slug":"vk-tests/else-route"} /-->',
			'do-blocks' => '<!-- wp:vk-tests/else-route /-->',
			'instance' => '<!-- wp:vk-tests/else-instance /-->',
		);
		try {
			$main = "\n<p>main</p>\n";
			$attributes = $this->build_attributes( $matches, $mode );
			$GLOBALS['comment_alt'] = 0;
			$GLOBALS['comment_thread_alt'] = 0;
			$route_output = do_blocks( $routes[ $route ] );
			$this->assertStringContainsString( '<p>fallback</p>', $route_output, '経路単独の描画結果' );
			// Compare fresh and cached rendering with the legacy lookup. / 初回とキャッシュ経由の描画を旧検索と比較する。
			$expected = vk_dynamic_if_block_render( $attributes, $main . $route_output );
			$markup = $this->build_saved_block( $attributes, $main . $routes[ $route ] );
			wp_cache_flush();
			foreach ( array( 1, 2 ) as $pass ) {
				$GLOBALS['comment_alt'] = 0;
				$GLOBALS['comment_thread_alt'] = 0;
				$this->assertSame( $expected, do_blocks( $markup ), '描画経路と else の位置 ' . $pass );
			}
		} finally {
			unregister_block_pattern( 'vk-tests/else-route' );
			unregister_block_type( 'vk-tests/else-route' );
			unregister_block_type( 'vk-tests/else-instance' );
			$GLOBALS['post'] = $original_post;
			foreach ( $original_counters as $name => $value ) {
				if ( null === $value ) {
					unset( $GLOBALS[ $name ] );
				} else {
					$GLOBALS[ $name ] = $value;
				}
			}
		}
	}

	/**
	 * Supply else render routes and conditions. / else の描画経路と条件を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_else_render_routes() {
		$cases = array();
		foreach ( array( 'block', 'query', 'comments', 'template-part', 'pattern', 'do-blocks', 'instance' ) as $route ) {
			foreach ( array( true, false ) as $matches ) {
				foreach ( array( 'conditions', 'legacy', 'request' ) as $mode ) {
					$cases[ $route . ' ' . $mode . ' 条件' . (int) $matches ] = array( $route, $matches, $mode );
				}
			}
		}
		return $cases;
	}

	/**
	 * Compare the first remaining else position with legacy lookup. / 出力に残った最初の else の位置を旧検索と比較する。
	 *
	 * @dataProvider provide_remaining_else_positions
	 * @param bool   $matches Condition result. / 条件の成立・不成立。
	 * @param string $mode Attribute format. / 属性形式。
	 */
	public function test_vk_dynamic_if_block_render_remaining_else( $matches, $mode ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$first = '<!-- wp:vk-blocks/dynamic-if-else --><div class="vk-dynamic-if-else-block"><p>first</p></div><!-- /wp:vk-blocks/dynamic-if-else -->';
		$first = '<!-- wp:group {"className":"omit-result"} --><div class="wp-block-group omit-result">' . $first . '</div><!-- /wp:group -->';
		$second = '<!-- wp:vk-blocks/dynamic-if-else --><div class="vk-dynamic-if-else-block"><p>second</p></div><!-- /wp:vk-blocks/dynamic-if-else -->';
		$filter = static function ( $content, $parsed_block ) {
			return 'omit-result' === ( $parsed_block['attrs']['className'] ?? '' ) ? '' : $content;
		};
		add_filter( 'render_block_core/group', $filter, 10, 2 );
		try {
			$attributes = $this->build_attributes( $matches, $mode );
			$main = '<p>main</p>';
			$expected = vk_dynamic_if_block_render( $attributes, $main . do_blocks( $first . $second ) );
			$markup = $this->build_saved_block( $attributes, $main . $first . $second );
			wp_cache_flush();
			$this->assertSame( $expected, do_blocks( $markup ), '出力に残った else の位置' );
			$this->assertSame( $expected, do_blocks( $markup ), '2回目の出力に残った else の位置' );
		} finally {
			remove_filter( 'render_block_core/group', $filter, 10 );
		}
	}

	/**
	 * Supply conditions for remaining else positions. / 出力に残る else の条件を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_remaining_else_positions() {
		return array(
			array( true, 'conditions' ), array( false, 'conditions' ),
			array( true, 'legacy' ), array( false, 'legacy' ),
			array( true, 'request' ), array( false, 'request' ),
		);
	}

	/**
	 * Keep standalone saved output byte-for-byte compatible. / 入れ子でない保存済み出力の完全一致を確認する。
	 */
	public function test_vk_dynamic_if_block_render_standalone() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		foreach ( array( 'conditions', 'legacy', 'groups', 'none' ) as $mode ) {
			foreach ( array( true, false ) as $matches ) {
				foreach ( array( 'vk-dynamic-if-else-block', 'wp-block-vk-blocks-dynamic-if-else' ) as $class_name ) {
					foreach ( array( null, '', "<p>else 日本語 &amp; spaces</p>\n" ) as $else ) {
						$main = "\n<p>main &amp; 日本語</p>\n";
						$else_output = null === $else ? '' : '<div class="' . $class_name . '"><div class="' . $class_name . '__content">' . $else . '</div></div>';
						$expected = $matches ? $main : $else_output;
						if ( 'groups' === $mode ) {
							$expected = $matches ? $main . $else_output : '';
						} elseif ( 'none' === $mode ) {
							$expected = $main . $else_output;
						}
						$markup = $this->build_saved_block( $this->build_attributes( $matches, $mode ), $main, $else, $class_name );
						$this->assertSame( $expected, do_blocks( $markup ), $mode . ' 入れ子なしの出力' );
					}
				}
			}
		}
	}

	/**
	 * Compare saved whitespace with the legacy lookup. / 保存形式の空白を旧検索の出力と比較する。
	 *
	 * @dataProvider provide_saved_whitespace
	 * @param bool   $matches Condition result. / 条件の成立・不成立。
	 * @param string $mode Attribute format. / 属性形式。
	 * @param string $class_name Else wrapper class. / else の外枠クラス。
	 * @param bool   $labelled Whether a saved label exists. / 保存済みラベルの有無。
	 * @param string $whitespace Leading whitespace. / 先頭の空白。
	 */
	public function test_vk_dynamic_if_block_render_saved_whitespace( $matches, $mode, $class_name, $labelled, $whitespace ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$attributes = $this->build_attributes( $matches, $mode );
		$main = "\n<p>main &amp; 日本語</p>\n";
		$label = $labelled ? '<div class="' . $class_name . '__label"><span>Else</span></div>' : '';
		$else = '<!-- wp:vk-blocks/dynamic-if-else -->' . $whitespace . '<div class="' . $class_name . '">' . $label . '<div class="' . $class_name . '__content"><p>fallback</p></div></div>' . "\n<!-- /wp:vk-blocks/dynamic-if-else -->\n";
		// Omitting the block instance selects the legacy lookup. / インスタンスを省略して旧検索を基準にする。
		$expected = vk_dynamic_if_block_render( $attributes, $main . do_blocks( $else ) );
		$markup = $this->build_saved_block( $attributes, $main . $else );
		wp_cache_flush();
		$this->assertSame( $expected, do_blocks( $markup ), '保存形式の空白と else の位置' );
		$this->assertSame( $expected, do_blocks( $markup ), '保存形式の空白と2回目の表示判定' );
	}

	/**
	 * Supply saved formats with leading whitespace. / 先頭に空白を持つ保存形式を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_saved_whitespace() {
		$cases = array();
		$formats = array(
			'現在の形式' => array( 'vk-dynamic-if-else-block', false ),
			'ラベル付き' => array( 'vk-dynamic-if-else-block', true ),
			'旧クラス名' => array( 'wp-block-vk-blocks-dynamic-if-else', false ),
		);
		foreach ( array( 'conditions', 'legacy', 'request', 'groups', 'none' ) as $mode ) {
			foreach ( array( true, false ) as $matches ) {
				foreach ( $formats as $name => $format ) {
					foreach ( array( '改行' => "\n", '複数の空白' => "\r\n\t " ) as $spacing => $whitespace ) {
						$cases[ $mode . ' ' . $name . ' ' . $spacing . ' 条件' . (int) $matches ] = array( $matches, $mode, $format[0], $format[1], $whitespace );
					}
				}
			}
		}
		return $cases;
	}

	/**
	 * Compare grouped else positions with the legacy lookup. / グループ内の else の位置を旧検索と比較する。
	 *
	 * @dataProvider provide_grouped_else_positions
	 * @param bool   $matches Condition result. / 条件の成立・不成立。
	 * @param string $mode Attribute format. / 属性形式。
	 * @param int    $depth Group depth. / グループの深さ。
	 */
	public function test_vk_dynamic_if_block_render_grouped_else( $matches, $mode, $depth ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$attributes = $this->build_attributes( $matches, $mode );
		$main = "\n<p>main</p>\n";
		$group = "<!-- wp:vk-blocks/dynamic-if-else -->\n<div class=\"vk-dynamic-if-else-block\"><div class=\"vk-dynamic-if-else-block__content\"><p>fallback</p></div></div>\n<!-- /wp:vk-blocks/dynamic-if-else -->";
		for ( $level = 0; $level < $depth; ++$level ) {
			$group = '<!-- wp:group --><div class="wp-block-group">' . $group . '</div><!-- /wp:group -->';
		}
		$expected = vk_dynamic_if_block_render( $attributes, $main . do_blocks( $group ) );
		$markup = $this->build_saved_block( $attributes, $main . $group );
		wp_cache_flush();
		$this->assertSame( $expected, do_blocks( $markup ), 'グループ内の else の位置' );
		$this->assertSame( $expected, do_blocks( $markup ), 'グループ内の else の2回目の表示判定' );
	}

	/**
	 * Supply group depths and condition formats. / グループの深さと条件形式を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_grouped_else_positions() {
		$cases = array();
		foreach ( array( 'conditions', 'legacy', 'request' ) as $mode ) {
			foreach ( array( true, false ) as $matches ) {
				foreach ( array( 1, 2 ) as $depth ) {
					$cases[ $mode . ' 条件' . (int) $matches . ' 深さ' . $depth ] = array( $matches, $mode, $depth );
				}
			}
		}
		return $cases;
	}

	/**
	 * Render grouped else positions across separate trees. / 別ツリーを経由したグループ内の else の位置を確認する。
	 *
	 * @dataProvider provide_separate_tree_combinations
	 * @param string $route Rendering route. / 描画経路。
	 * @param bool   $outer_matches Outer condition. / 外側の条件。
	 * @param bool   $inner_matches Inner condition. / 内側の条件。
	 * @param bool   $outer_else Outer else presence. / 外側の else の有無。
	 * @param bool   $inner_else Inner else presence. / 内側の else の有無。
	 */
	public function test_vk_dynamic_if_block_render_grouped_separate_trees( $route, $outer_matches, $inner_matches, $outer_else, $inner_else ) {
		$inner = $this->build_saved_block( $this->build_attributes( $inner_matches ), '<p>inner-main</p>', $inner_else ? '<p>inner-else</p>' : null );
		$post_id = self::factory()->post->create( array( 'post_content' => $inner ) );
		$this->go_to( get_permalink( $post_id ) );
		$original_post = $GLOBALS['post'];
		$GLOBALS['post'] = get_post( $post_id );
		$pattern_id = self::factory()->post->create( array( 'post_type' => 'wp_block', 'post_content' => $inner ) );
		$routes = array(
			'query'        => '<!-- wp:query {"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template -->' . $inner . '<!-- /wp:post-template --></div><!-- /wp:query -->',
			'post-content' => '<!-- wp:post-content /-->',
			'block'        => '<!-- wp:block {"ref":' . $pattern_id . '} /-->',
			'do-blocks'    => '<!-- wp:vk-tests/grouped-tree /-->',
		);
		register_block_type( 'vk-tests/grouped-tree', array( 'render_callback' => static function () use ( $inner ) {
			return do_blocks( $inner );
		} ) );
		try {
			$route_output = do_blocks( $routes[ $route ] );
			$attributes = $this->build_attributes( $outer_matches );
			$else = $outer_else ? "<!-- wp:vk-blocks/dynamic-if-else -->\n<div class=\"vk-dynamic-if-else-block\"><div class=\"vk-dynamic-if-else-block__content\"><p>outer-else</p></div></div>\n<!-- /wp:vk-blocks/dynamic-if-else -->" : '';
			$group_start = '<!-- wp:group --><div class="wp-block-group">';
			$group_end = '</div><!-- /wp:group -->';
			// Resolve the saved tree's branch before inserting independent tree output. / 保存ツリーの分岐を決めてから別ツリーの描画結果を入れる。
			$reference = do_blocks( $group_start . '<p>outer-before</p><!-- separate-tree-result --><p>outer-after</p>' . $else . $group_end );
			$expected = str_replace( '<!-- separate-tree-result -->', $route_output, vk_dynamic_if_block_render( $attributes, $reference ) );
			$markup = $this->build_saved_block( $attributes, $group_start . '<p>outer-before</p>' . $routes[ $route ] . '<p>outer-after</p>' . $else . $group_end );
			wp_cache_flush();
			$this->assertSame( $expected, do_blocks( $markup ), '別ツリーとグループ内の else の位置' );
			$this->assertSame( $expected, do_blocks( $markup ), '別ツリーとグループ内の else の2回目の表示判定' );
		} finally {
			unregister_block_type( 'vk-tests/grouped-tree' );
			$GLOBALS['post'] = $original_post;
		}
	}

	/**
	 * Identify direct else blocks independently of authored HTML. / 投稿中の HTML と直下の else ブロックを区別する。
	 */
	public function test_vk_dynamic_if_block_render_direct_else() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$main = '<p>vk-dynamic-if-else-block</p><div class="vk-dynamic-if-else-block">authored</div>';
		foreach ( array( 'conditions', 'legacy', 'request' ) as $mode ) {
			foreach ( array( true, false ) as $matches ) {
				foreach ( array( true, false ) as $has_else ) {
					$markup = $this->build_saved_block( $this->build_attributes( $matches, $mode ), $main, $has_else ? '<p>fallback</p>' : null );
					$expected = $matches ? $main : ( $has_else ? '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>' : '' );
					$this->assertSame( $expected, do_blocks( $markup ), $mode . ' 本文と直下の else の識別' );
				}
			}
		}
		// The deprecated saved wrapper still belongs to a direct else block. / 旧保存形式の外枠も直下の else ブロックに属する。
		$labelled = '<!-- wp:vk-blocks/dynamic-if-else --><div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__label"><span>Else</span></div><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div><!-- /wp:vk-blocks/dynamic-if-else -->';
		$this->assertSame( '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__label"><span>Else</span></div><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>', do_blocks( $this->build_saved_block( $this->build_attributes( false ), '<p>main</p>' . $labelled ) ) );
	}

	/**
	 * Render nested choices through a filtered group. / フィルタ付きグループを経由した入れ子の表示判定を確認する。
	 *
	 * @dataProvider provide_filtered_tree_positions
	 * @param bool $matches   Outer condition. / 外側の条件。
	 * @param bool $has_inner Nested Dynamic If presence. / 内側の Dynamic If の有無。
	 */
	public function test_vk_dynamic_if_block_render_filtered_tree( $matches, $has_inner ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$inner = $this->build_saved_block( $this->build_attributes( false ), '<p>inner-main</p>', '<p>inner-else</p>' );
		$group = '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$remove_comments = static function ( $content ) {
			return preg_replace( '/<!--.*?-->/s', '', $content );
		};
		add_filter( 'render_block_core/group', $remove_comments );
		try {
			$expected = do_blocks( $group );
			$this->assertStringContainsString( '<p>inner-else</p>', $expected );
			$this->assertSame( $expected, do_blocks( $this->build_saved_block( $this->build_attributes( true ), $group, '<p>outer-else</p>' ) ) );

			$attributes = $this->build_attributes( $matches );
			$group_start = '<!-- wp:group --><div class="wp-block-group">';
			$group_end = '</div><!-- /wp:group -->';
			$else = '<!-- wp:vk-blocks/dynamic-if-else --><div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>outer-else</p></div></div><!-- /wp:vk-blocks/dynamic-if-else -->';
			// Resolve the outer boundary before inserting the inner else output. / 内側の else の出力を入れる前に外側の切れ目を決める。
			$placeholder = $has_inner ? '<p>inner-result</p>' : '';
			$reference = do_blocks( $group_start . '<p>outer-main</p>' . $placeholder . '<p>outer-after</p>' . $else . $group_end );
			$expected = str_replace( '<p>inner-result</p>', do_blocks( $inner ), vk_dynamic_if_block_render( $attributes, $reference ) );
			$markup = $this->build_saved_block( $attributes, $group_start . '<p>outer-main</p>' . ( $has_inner ? $inner : '' ) . '<p>outer-after</p>' . $else . $group_end );
			wp_cache_flush();
			$this->assertSame( $expected, do_blocks( $markup ), 'コメント除去後のグループ内の外側 else の位置' );
			$cache_keys = array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] );
			$this->assertSame( $expected, do_blocks( $markup ), 'コメント除去後の2回目の表示判定' );
			$this->assertSame( $cache_keys, array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] ), '2回目も同じキャッシュキーを使用' );
		} finally {
			remove_filter( 'render_block_core/group', $remove_comments );
		}
	}

	/**
	 * Supply filtered group layouts and outer conditions. / コメントを除去するグループの配置と外側の条件を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_filtered_tree_positions() {
		return array(
			'内側なし・外側成立'       => array( true, false ),
			'内側なし・外側不成立'     => array( false, false ),
			'内側elseあり・外側成立'   => array( true, true ),
			'内側elseあり・外側不成立' => array( false, true ),
		);
	}

	/**
	 * Preserve a commented else boundary through a filtered group. / コメントで始まる else の切れ目をグループ経由でも保持する。
	 *
	 * @dataProvider provide_filtered_tree_positions
	 * @param bool $matches Outer condition. / 外側の条件。
	 * @param bool $has_inner Nested Dynamic If presence. / 内側の Dynamic If の有無。
	 */
	public function test_vk_dynamic_if_block_render_commented_filtered_tree( $matches, $has_inner ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$prepend_comments = static function ( $content, $block ) {
			return 'vk-blocks/dynamic-if-else' === $block['blockName'] ? "<!-- before > else --> \n<!-- second -->\t" . $content : $content;
		};
		$remove_comments = static function ( $content ) {
			return preg_replace( '/<!--.*?-->/s', '', $content );
		};
		add_filter( 'render_block', $prepend_comments, 10, 2 );
		add_filter( 'render_block_core/group', $remove_comments );
		try {
			$attributes = $this->build_attributes( $matches );
			$inner = $this->build_saved_block( $this->build_attributes( false ), '<p>inner-main</p>', '<p>inner-else</p>' );
			$group_start = '<!-- wp:group --><div class="wp-block-group">';
			$group_end = '</div><!-- /wp:group -->';
			$else = '<!-- wp:vk-blocks/dynamic-if-else --><div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>outer-else</p></div></div><!-- /wp:vk-blocks/dynamic-if-else -->';
			// Resolve the outer choice before inserting the inner result. / 内側の出力を入れる前に外側の分岐を確定する。
			$placeholder = $has_inner ? '<p>inner-result</p>' : '';
			$reference = do_blocks( $group_start . '<p>outer-main</p>' . $placeholder . '<p>outer-after</p>' . $else . $group_end );
			$expected = str_replace( '<p>inner-result</p>', $remove_comments( do_blocks( $inner ) ), vk_dynamic_if_block_render( $attributes, $reference ) );
			$markup = $this->build_saved_block( $attributes, $group_start . '<p>outer-main</p>' . ( $has_inner ? $inner : '' ) . '<p>outer-after</p>' . $else . $group_end );
			wp_cache_flush();
			$this->assertSame( $expected, do_blocks( $markup ), '先頭コメント追加・祖先コメント除去後の分岐' );
			$cache_keys = array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] );
			$this->assertSame( $expected, do_blocks( $markup ), 'キャッシュ経由の2回目の分岐' );
			$this->assertSame( $cache_keys, array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] ) );
			$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $expected );
			$this->assertStringNotContainsString( vk_dynamic_if_block_get_else_marker(), $expected );
		} finally {
			remove_filter( 'render_block', $prepend_comments, 10 );
			remove_filter( 'render_block_core/group', $remove_comments );
		}
	}

	/**
	 * Mark the first tag after leading comments. / 先頭コメントの後の最初のタグに目印を付ける。
	 *
	 * @dataProvider provide_commented_else_content
	 * @param string $prefix Leading whitespace/comments. / 先頭の空白・コメント。
	 * @param string $tag First opening tag name. / 最初の開始タグ名。
	 * @param string $suffix Remaining markup. / 残りの HTML。
	 */
	public function test_vk_dynamic_if_block_mark_else_content_comments( $prefix, $tag, $suffix ) {
		$content = $prefix . '<' . $tag . $suffix;
		$whitespace_length = strspn( $prefix, " \t\n\r\f\v" );
		$expected = substr( $prefix, 0, $whitespace_length ) . vk_dynamic_if_block_get_else_marker() . substr( $prefix, $whitespace_length ) . '<' . $tag . vk_dynamic_if_block_get_else_attribute() . $suffix;
		for ( $render = 0; $render < 2; ++$render ) {
			$marked = vk_dynamic_if_block_mark_else_content( $content );
			$this->assertSame( $expected, $marked );
			$this->assertSame( $content, vk_dynamic_if_block_remove_else_markers( $marked ) );
		}
		// Verify restored boundaries with comments retained or removed, including cache hits. / コメントの有無それぞれで復元位置とキャッシュ経由の分岐を確認する。
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$attributes = $this->build_attributes( true );
		$block = new WP_Block( parse_blocks( $this->build_saved_block( $attributes, '' ) )[0] );
		foreach ( array( false, true ) as $remove_comments ) {
			$marked = vk_dynamic_if_block_mark_else_content( $content );
			$main_whitespace = substr( $prefix, 0, $whitespace_length );
			if ( $remove_comments ) {
				$marked = preg_replace( '/<!--.*?-->/s', '', $marked );
				$main_whitespace = preg_replace( '/<!--.*?-->/s', '', $prefix );
			}
			wp_cache_flush();
			$this->assertSame( '<p>main</p>' . $main_whitespace, vk_dynamic_if_block_render( $attributes, '<p>main</p>' . $marked, $block ) );
			$cache_keys = array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] );
			$this->assertSame( '<p>main</p>' . $main_whitespace, vk_dynamic_if_block_render( $attributes, '<p>main</p>' . $marked, $block ) );
			$this->assertSame( $cache_keys, array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] ) );
		}
	}

	/**
	 * Supply comment prefixes and compatible opening tags. / コメントの形と互換性を確認する開始タグを返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_commented_else_content() {
		return array(
			'コメントなし' => array( '', 'div', ' class="else"><p>fallback</p></div>' ),
			'先頭空白のみ' => array( " \n\t", 'div', '><p>fallback</p></div>' ),
			'コメント1つ' => array( '<!-- first -->', 'div', '><p>fallback</p></div>' ),
			'コメント複数' => array( '<!-- first --><!-- second -->', 'div', '><p>fallback</p></div>' ),
			'コメント間の空白' => array( " \n<!-- first --> \t<!-- second -->\n ", 'div', '><p>fallback</p></div>' ),
			'コメント内の山括弧と改行' => array( "<!-- first >\nsecond -->", 'div', '><p>fallback</p></div>' ),
			'大文字タグ' => array( '<!-- first -->', 'DIV', '><p>fallback</p></DIV>' ),
			'void要素' => array( '<!-- first -->', 'hr', ' />' ),
		);
	}

	/**
	 * Preserve commented else content without an opening tag. / 開始タグのないコメント付き else の内容を保つ。
	 *
	 * @dataProvider provide_commented_else_content_without_opening_tag
	 * @param string $content Else content. / else の内容。
	 */
	public function test_vk_dynamic_if_block_mark_else_content_without_opening_tag( $content ) {
		$whitespace_length = strspn( $content, " \t\n\r\f\v" );
		$expected = substr( $content, 0, $whitespace_length ) . vk_dynamic_if_block_get_else_marker() . substr( $content, $whitespace_length );
		$marked = vk_dynamic_if_block_mark_else_content( $content );
		$this->assertSame( $expected, $marked );
		$this->assertSame( PREG_NO_ERROR, preg_last_error() );
		$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $marked );
		$this->assertSame( $content, vk_dynamic_if_block_remove_else_markers( $marked ) );
	}

	/**
	 * Supply commented content without an opening tag. / 開始タグのないコメント付きの内容を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_commented_else_content_without_opening_tag() {
		$prefix = " \n\t" . str_repeat( "<!-- first --> \n", 100 );
		return array(
			'テキスト' => array( $prefix . 'fallback' ),
			'終了タグ' => array( $prefix . '</div>' ),
			'コメントのみ' => array( $prefix ),
			'未完のコメント' => array( $prefix . '<!-- unfinished' ),
		);
	}

	/**
	 * Render commented else content without an opening tag. / 開始タグのないコメント付き else の内容を描画する。
	 */
	public function test_vk_dynamic_if_block_render_commented_else_without_opening_tag() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$attributes = $this->build_attributes( false );
		$block = new WP_Block( parse_blocks( $this->build_saved_block( $attributes, '' ) )[0] );
		$content = str_repeat( '<!-- first -->', 100 ) . 'fallback';
		wp_cache_flush();
		for ( $render = 0; $render < 2; ++$render ) {
			$marked = vk_dynamic_if_block_mark_else_content( $content );
			$output = vk_dynamic_if_block_render( $attributes, '<p>main</p>' . $marked, $block );
			$this->assertSame( $content, $output );
			$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $output );
			$this->assertStringNotContainsString( 'vk-dynamic-if-render-', $output );
		}
	}

	/**
	 * Cover retained else wrappers, deeper branches and siblings. / 残る else 外枠・深い分岐・兄弟を確認する。
	 */
	public function test_vk_dynamic_if_block_render_nested_branches() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$yes = $this->build_attributes( true );
		$no = $this->build_attributes( false );
		$else_output = '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>';
		$inner = $this->build_saved_block( $no, '<p>hidden</p>', '<p>fallback</p>' );
		$legacy_inner = $this->build_saved_block( $no, '<p>hidden</p>', '<p>fallback</p>', 'wp-block-vk-blocks-dynamic-if-else' );
		$cases = array(
			'3段の本文' => array( $this->build_saved_block( $yes, $this->build_saved_block( $yes, $inner ) ), $else_output ),
			'else の中の入れ子' => array( $this->build_saved_block( $no, '<p>hidden</p>', $inner ), '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content">' . $else_output . '</div></div>' ),
			'else の中の成立する入れ子' => array( $this->build_saved_block( $no, '<p>hidden</p>', $this->build_saved_block( $yes, '<p>visible</p>', '<p>hidden</p>' ) ), '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>visible</p></div></div>' ),
			'複数の内側ブロック' => array( $this->build_saved_block( $yes, $inner . '<p>between</p>' . $inner . '<p>after</p>', '<p>hidden</p>' ), $else_output . '<p>between</p>' . $else_output . '<p>after</p>' ),
			'旧形式の内側 else' => array( $this->build_saved_block( $yes, $legacy_inner . '<p>after</p>' ), '<div class="wp-block-vk-blocks-dynamic-if-else"><div class="wp-block-vk-blocks-dynamic-if-else__content"><p>fallback</p></div></div><p>after</p>' ),
			'旧形式の内側 else を外側で非表示' => array( $this->build_saved_block( $no, $legacy_inner ), '' ),
			'グループ経由の入れ子' => array( $this->build_saved_block( $yes, '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->', '<p>hidden</p>' ), do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $else_output . '</div><!-- /wp:group -->' ) ),
		);
		foreach ( array( 'groups', 'none' ) as $mode ) {
			$passthrough = $this->build_saved_block( $this->build_attributes( true, $mode ), '<p>main</p>', '<p>fallback</p>' );
			$cases[ $mode . ' 内側の出力を保持' ] = array( $this->build_saved_block( $yes, $passthrough . '<p>after</p>', '<p>hidden</p>' ), '<p>main</p>' . $else_output . '<p>after</p>' );
			$cases[ $mode . ' 内側の else を外側で非表示' ] = array( $this->build_saved_block( $no, $passthrough ), '' );
		}
		foreach ( $cases as $name => $case ) {
			$this->assertSame( $case[1], do_blocks( $case[0] ), $name );
			$this->assertSame( $case[1], do_blocks( $case[0] ), $name . ' 2回目' );
		}
	}

	/**
	 * Reuse stable cache keys when direct else results are marked. / 直下の else を目印化しても同じキャッシュキーを使う。
	 */
	public function test_vk_dynamic_if_block_render_nested_cache() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		foreach ( array( 'conditions', 'legacy' ) as $mode ) {
			wp_cache_flush();
			$attributes = $this->build_attributes( true, $mode );
			$inner = $this->build_saved_block( $this->build_attributes( false ), '<p>hidden</p>', '<p>inner-else</p>' );
			$markup = $this->build_saved_block( $attributes, $inner, '<p>outer-else</p>' );
			$this->assertSame( '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>inner-else</p></div></div>', do_blocks( $markup ) );
			$cache = $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'];
			$this->assertCount( 2, $cache, $mode . ' 内側・外側の判定を保存' );
			$key = array_search( 'true', $cache, true );
			$this->assertNotFalse( $key );
			$this->assertSame( 'true', wp_cache_get( $key, 'vk_dynamic_if_block' ), $mode . ' 退避前のHTMLで保存' );
			// Reverse the cached judgement to prove the second render reads it. / 2回目がキャッシュを読むことを逆の判定値で確認する。
			wp_cache_set( $key, 'false', 'vk_dynamic_if_block', 60 );
			$this->assertSame( '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>outer-else</p></div></div>', do_blocks( $markup ), $mode . ' キャッシュ経由で外側の else を表示' );
			$this->assertSame( array_keys( $cache ), array_keys( $GLOBALS['wp_object_cache']->cache['vk_dynamic_if_block'] ), $mode . ' 2回目も同じキーを使用' );
			wp_cache_delete( $key, 'vk_dynamic_if_block' );
		}
	}

	/**
	 * Exercise every three-level branch choice. / 3段のすべての分岐を確認する。
	 */
	public function test_vk_dynamic_if_block_render_three_levels() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$prefix = '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content">';
		foreach ( array( true, false ) as $outer_matches ) {
			foreach ( array( true, false ) as $middle_matches ) {
				foreach ( array( true, false ) as $inner_matches ) {
					foreach ( array( true, false ) as $middle_in_main ) {
						foreach ( array( true, false ) as $inner_in_main ) {
							$inner = $this->build_saved_block( $this->build_attributes( $inner_matches ), '<p>leaf-main</p>', '<p>leaf-else</p>' );
							$inner_output = $inner_matches ? '<p>leaf-main</p>' : $prefix . '<p>leaf-else</p></div></div>';
							$middle = $this->build_saved_block( $this->build_attributes( $middle_matches ), $inner_in_main ? $inner : '<p>middle-main</p>', $inner_in_main ? '<p>middle-else</p>' : $inner );
							$middle_output = $middle_matches ? ( $inner_in_main ? $inner_output : '<p>middle-main</p>' ) : $prefix . ( $inner_in_main ? '<p>middle-else</p>' : $inner_output ) . '</div></div>';
							$markup = $this->build_saved_block( $this->build_attributes( $outer_matches ), $middle_in_main ? $middle : '<p>outer-main</p>', $middle_in_main ? '<p>outer-else</p>' : $middle );
							$expected = $outer_matches ? ( $middle_in_main ? $middle_output : '<p>outer-main</p>' ) : $prefix . ( $middle_in_main ? '<p>outer-else</p>' : $middle_output ) . '</div></div>';
							$this->assertSame( $expected, do_blocks( $markup ) );
							$this->assertSame( $expected, do_blocks( $markup ), '3段の2回目の描画' );
						}
					}
				}
			}
		}
	}

	/**
	 * Preserve authored comments while marking else positions. / 投稿中のコメントを保ちながら else の位置を識別する。
	 */
	public function test_vk_dynamic_if_block_mark_else_content() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$authored_token = '<!-- vk-dynamic-if-render-00000000-0000-4000-8000-000000000000 -->';
		$inner = $this->build_saved_block( $this->build_attributes( true ), '<p>vk-dynamic-if-else-block</p>', '<p>hidden</p>' );
		$markup = $this->build_saved_block( $this->build_attributes( true ), $authored_token . $inner . '<p>after</p>', '<p>hidden</p>' );
		$observed_outputs = array();
		$observe_token = static function ( $content ) use ( &$observed_outputs ) {
			$observed_outputs[] = $content;
			return $content;
		};
		add_filter( 'render_block_vk-blocks/dynamic-if-else', $observe_token, PHP_INT_MAX );
		try {
			$this->assertSame( $authored_token . '<p>vk-dynamic-if-else-block</p><p>after</p>', do_blocks( $markup ) );
			$this->assertCount( 2, $observed_outputs );
			foreach ( $observed_outputs as $output ) {
				$this->assertMatchesRegularExpression( '/^<!-- vk-dynamic-if-render-[0-9a-f]{32} --><div/', $output );
				$this->assertStringContainsString( '<p>hidden</p>', $output );
			}
			$this->assertSame( $observed_outputs[0], $observed_outputs[1], '同じリクエストでは同じ切れ目を使う' );
		} finally {
			remove_filter( 'render_block_vk-blocks/dynamic-if-else', $observe_token, PHP_INT_MAX );
		}
		$this->assertSame( $authored_token . '<p>vk-dynamic-if-else-block</p><p>after</p>', do_blocks( $markup ), '2回目も投稿中のコメントを保持' );
		// A stored marker from a different request is ordinary authored content. / 別リクエストの目印は通常の投稿内容として扱う。
		$other_token = preg_replace_callback( '/render-([0-9a-f])/', static function ( $match ) {
			return 'render-' . ( '0' === $match[1] ? '1' : '0' );
		}, vk_dynamic_if_block_get_else_marker() );
		$replay = $this->build_saved_block( $this->build_attributes( true ), $other_token . $inner . '<p>after</p>', '<p>hidden</p>' );
		$this->assertSame( $other_token . '<p>vk-dynamic-if-else-block</p><p>after</p>', do_blocks( $replay ) );
	}

	/**
	 * Keep empty else results and normalize markers in returned HTML. / 空の else と返却 HTML の目印除去を確認する。
	 */
	public function test_vk_dynamic_if_block_remove_else_markers() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		foreach ( array( '', " \r\n\t" ) as $empty ) {
			$this->assertSame( $empty, vk_dynamic_if_block_mark_else_content( $empty ) );
			$filter = static function () use ( $empty ) {
				return $empty;
			};
			add_filter( 'render_block_vk-blocks/dynamic-if-else', $filter, 10 );
			try {
				foreach ( array( true, false ) as $matches ) {
					$attributes = $this->build_attributes( $matches );
					$expected = vk_dynamic_if_block_render( $attributes, '<p>main</p>' . $empty );
					$this->assertSame( $expected, do_blocks( $this->build_saved_block( $attributes, '<p>main</p>', '<p>fallback</p>' ) ) );
				}
			} finally {
				remove_filter( 'render_block_vk-blocks/dynamic-if-else', $filter, 10 );
			}
		}
		$clean_attribute = '<div data-vk-dynamic-if-else="authored"><p>fallback</p></div>';
		$this->assertSame( $clean_attribute, vk_dynamic_if_block_remove_else_markers( vk_dynamic_if_block_mark_else_content( $clean_attribute ) ), '一時属性だけを除き投稿中の属性は保持' );
		$this->assertSame( $clean_attribute, vk_dynamic_if_block_remove_else_markers( preg_replace( '/<!--.*?-->/s', '', vk_dynamic_if_block_mark_else_content( $clean_attribute ) ) ), 'コメント除去後も一時属性を除去' );
		$marker = vk_dynamic_if_block_get_else_marker();
		$html = '<p>main</p>' . $marker . '<div class="vk-dynamic-if-else-block">first' . $marker . 'second</div>';
		$clean = str_replace( $marker, '', $html );
		$this->assertSame( $clean, vk_dynamic_if_block_remove_else_markers( $html ) );
		// Direct calls still use the saved HTML lookup after normalization. / 直接呼び出しは目印を除いた保存 HTML の旧検索を使う。
		foreach ( array( true, false ) as $matches ) {
			$attributes = $this->build_attributes( $matches );
			$this->assertSame( vk_dynamic_if_block_render( $attributes, $clean ), vk_dynamic_if_block_render( $attributes, $html ) );
		}
		$block = new WP_Block( parse_blocks( $this->build_saved_block( $this->build_attributes( false ), '' ) )[0] );
		$this->assertSame( '<div class="vk-dynamic-if-else-block">firstsecond</div>', vk_dynamic_if_block_render( $this->build_attributes( false ), $html, $block ) );
	}

	/**
	 * Compare a Custom HTML else wrapper with the legacy lookup. / Custom HTML ブロックに書いた else の外枠を旧検索と比較する。
	 *
	 * @dataProvider provide_html_else_layouts
	 * @param bool   $matches Condition result. / 条件の成立・不成立。
	 * @param string $mode Attribute format. / 属性形式。
	 * @param string $class_name Else wrapper class attribute value. / else の外枠の class 属性の値。
	 * @param int    $depth Group depth. / グループの深さ。
	 */
	public function test_vk_dynamic_if_block_mark_html_else_content( $matches, $mode, $class_name, $depth ) {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$attributes = $this->build_attributes( $matches, $mode );
		$main = "\n<p>main</p>\n";
		$part = $this->build_saved_html_block( '<div class="' . $class_name . '"><p>fallback</p></div>' );
		for ( $level = 0; $level < $depth; ++$level ) {
			$part = '<!-- wp:group --><div class="wp-block-group">' . $part . '</div><!-- /wp:group -->';
		}
		// Omitting the block instance selects the legacy lookup. / インスタンスを省略して旧検索を基準にする。
		$expected = vk_dynamic_if_block_render( $attributes, $main . do_blocks( $part ) );
		$this->assertStringContainsString( $matches ? '<p>main</p>' : '<p>fallback</p>', $expected, '旧検索の基準値' );
		$this->assertStringNotContainsString( $matches ? '<p>fallback</p>' : '<p>main</p>', $expected, '旧検索の基準値' );
		$markup = $this->build_saved_block( $attributes, $main . $part );
		wp_cache_flush();
		// Render twice to include the cached judgement. / キャッシュ経由の判定も含めて2回描画する。
		foreach ( array( 1, 2 ) as $pass ) {
			$output = do_blocks( $markup );
			$this->assertSame( $expected, $output, 'Custom HTML の else の外枠の位置 ' . $pass );
			$this->assertStringNotContainsString( 'vk-dynamic-if-render-', $output );
			$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $output );
		}
	}

	/**
	 * Supply Custom HTML else layouts and conditions. / Custom HTML ブロックの else の配置と条件を返す。
	 *
	 * @return array Test cases. / テストケース。
	 */
	public function provide_html_else_layouts() {
		$class_names = array(
			'vk-dynamic-if-else-block'           => 'vk-dynamic-if-else-block',
			'wp-block-vk-blocks-dynamic-if-else' => 'wp-block-vk-blocks-dynamic-if-else',
			'スペースの後に追加クラス'           => 'vk-dynamic-if-else-block extra',
			'改行の後に追加クラス'               => "wp-block-vk-blocks-dynamic-if-else\nvk-dynamic-if-else-block",
		);
		$cases = array();
		foreach ( array( 'conditions', 'legacy', 'request' ) as $mode ) {
			foreach ( array( true, false ) as $matches ) {
				foreach ( $class_names as $class_label => $class_name ) {
					foreach ( array( 'Dynamic If の直下' => 0, 'グループの中' => 1 ) as $layout => $depth ) {
						$cases[ $mode . ' ' . $class_label . ' ' . $layout . ' 条件' . (int) $matches ] = array( $matches, $mode, $class_name, $depth );
					}
				}
			}
		}
		return $cases;
	}

	/**
	 * Assign Custom HTML and block else wrappers to their own Dynamic If. / Custom HTML の else と else ブロックをそれぞれの Dynamic If に属させる。
	 */
	public function test_vk_dynamic_if_block_mark_html_else_content_nested() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$html_else = static function ( $text ) {
			return '<div class="vk-dynamic-if-else-block"><p>' . $text . '</p></div>';
		};
		$block_else = static function ( $text ) {
			return '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>' . $text . '</p></div></div>';
		};
		// Each layout lists whether the outer and inner else are written in Custom HTML. / 外側・内側の else を Custom HTML に書くかを配置ごとに指定する。
		$layouts = array(
			'外側に Custom HTML の else・内側に else ブロック' => array( true, false ),
			'内側に Custom HTML の else・外側に else ブロック' => array( false, true ),
			'外側・内側とも Custom HTML の else'              => array( true, true ),
		);
		foreach ( $layouts as $layout => list( $outer_html, $inner_html ) ) {
			foreach ( array( 'conditions', 'legacy' ) as $mode ) {
				foreach ( array( true, false ) as $outer_matches ) {
					foreach ( array( true, false ) as $inner_matches ) {
						// Build the inner block and its expected output. / 内側のブロックと期待する出力を組み立てる。
						$inner_attributes = $this->build_attributes( $inner_matches, $mode );
						if ( $inner_html ) {
							$inner = $this->build_saved_block( $inner_attributes, '<p>inner-main</p>' . $this->build_saved_html_block( $html_else( 'inner-else' ) ) );
							$inner_output = $inner_matches ? "<p>inner-main</p>\n" : $html_else( 'inner-else' ) . "\n";
						} else {
							$inner = $this->build_saved_block( $inner_attributes, '<p>inner-main</p>', '<p>inner-else</p>' );
							$inner_output = $inner_matches ? '<p>inner-main</p>' : $block_else( 'inner-else' );
						}
						// Build the outer block and its expected output. / 外側のブロックと期待する出力を組み立てる。
						$outer_attributes = $this->build_attributes( $outer_matches, $mode );
						if ( $outer_html ) {
							$markup = $this->build_saved_block( $outer_attributes, '<p>outer-main</p>' . $inner . $this->build_saved_html_block( $html_else( 'outer-else' ) ) );
							$expected = $outer_matches ? '<p>outer-main</p>' . $inner_output . "\n" : $html_else( 'outer-else' ) . "\n";
						} else {
							$markup = $this->build_saved_block( $outer_attributes, '<p>outer-main</p>' . $inner, '<p>outer-else</p>' );
							$expected = $outer_matches ? '<p>outer-main</p>' . $inner_output : $block_else( 'outer-else' );
						}
						$name = sprintf( '%s %s 外側条件%d 内側条件%d', $layout, $mode, $outer_matches, $inner_matches );
						wp_cache_flush();
						foreach ( array( 1, 2 ) as $pass ) {
							$output = do_blocks( $markup );
							$this->assertSame( $expected, $output, $name . ' ' . $pass );
							$this->assertStringNotContainsString( 'vk-dynamic-if-render-', $output, $name );
							$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $output, $name );
						}
					}
				}
			}
		}
	}

	/**
	 * Keep Custom HTML that does not start with an else wrapper in the main content. / else の外枠で始まらない Custom HTML ブロックを本文として扱う。
	 */
	public function test_vk_dynamic_if_block_mark_html_else_content_middle() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$else_output = '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>';
		$test_cases = array(
			array(
				'test_condition_name' => '段落の後に else の外枠がある場合 => 本文として表示',
				'html'                => '<p>intro</p><div class="vk-dynamic-if-else-block"><p>authored</p></div>',
			),
			array(
				'test_condition_name' => 'テキストの後に旧クラス名の外枠がある場合 => 本文として表示',
				'html'                => 'intro <div class="wp-block-vk-blocks-dynamic-if-else"><p>authored</p></div>',
			),
			array(
				'test_condition_name' => '先頭のクラス名が else の外枠のクラス名でない場合 => 本文として表示',
				'html'                => '<div class="note vk-dynamic-if-else-block"><p>authored</p></div>',
			),
			array(
				'test_condition_name' => '先頭のクラス名が else の外枠のクラス名に文字が続く別の名前の場合 => 本文として表示',
				'html'                => '<div class="vk-dynamic-if-else-block-note"><p>authored</p></div>',
			),
			array(
				'test_condition_name' => '先頭のクラス名が旧クラス名に __label が続く名前の場合 => 本文として表示',
				'html'                => '<div class="wp-block-vk-blocks-dynamic-if-else__label"><p>authored</p></div>',
			),
		);
		foreach ( $test_cases as $case ) {
			foreach ( array( 'conditions', 'legacy' ) as $mode ) {
				foreach ( array( true, false ) as $matches ) {
					foreach ( array( true, false ) as $has_else ) {
						$attributes = $this->build_attributes( $matches, $mode );
						$markup = $this->build_saved_block( $attributes, '<p>main</p>' . $this->build_saved_html_block( $case['html'] ), $has_else ? '<p>fallback</p>' : null );
						$expected = $matches ? "<p>main</p>\n" . $case['html'] . "\n" : ( $has_else ? $else_output : '' );
						$name = sprintf( '%s %s 条件%d else ブロック%d', $case['test_condition_name'], $mode, $matches, $has_else );
						wp_cache_flush();
						foreach ( array( 1, 2 ) as $pass ) {
							$output = do_blocks( $markup );
							$this->assertSame( $expected, $output, $name . ' ' . $pass );
							$this->assertStringNotContainsString( 'vk-dynamic-if-render-', $output, $name );
							$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $output, $name );
						}
					}
				}
			}
		}
	}

	/**
	 * Provide Custom HTML start-tag forms. / Custom HTML の開始タグの形を返す。
	 *
	 * @return array Start-tag cases. / 開始タグのケース。
	 */
	public static function provide_html_else_start_tags() {
		$test_cases = array(
			array(
				'test_condition_name' => '段落 => そのまま',
				'html'                => '<p>text</p>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => '途中に else の外枠 => そのまま',
				'html'                => '<p>intro</p><div class="vk-dynamic-if-else-block"><p>authored</p></div>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => '先頭のクラス名が else の外枠のクラス名でない => そのまま',
				'html'                => '<div class="note vk-dynamic-if-else-block"><p>authored</p></div>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'コメントの後に else の外枠 => else ブロックと同じ目印を付ける',
				'html'                => '<!-- note --><div class="vk-dynamic-if-else-block"><p>authored</p></div>',
				'marked'              => true,
			),
			array(
				'test_condition_name' => '閉じていないコメントで始まる => そのまま',
				'html'                => '<!-- note <div class="vk-dynamic-if-else-block"><p>authored</p></div>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠の文字列の途中で終わる => そのまま',
				'html'                => '<div class="vk-dynamic-if-else',
				'marked'              => false,
			),
			array(
				'test_condition_name' => '空白のみ => そのまま',
				'html'                => " \t",
				'marked'              => false,
			),
			array(
				'test_condition_name' => '空 => そのまま',
				'html'                => '',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠で始まる => else ブロックと同じ目印を付ける',
				'html'                => '<div class="vk-dynamic-if-else-block"><p>fallback</p></div>',
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'else ブロックの保存形式 => else ブロックと同じ目印を付ける',
				'html'                => '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>',
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'ラベル付きの else ブロックの保存形式 => else ブロックと同じ目印を付ける',
				'html'                => '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__label"><span>Else</span></div><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>',
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名の後にスペースと追加クラス => else ブロックと同じ目印を付ける',
				'html'                => '<div class="vk-dynamic-if-else-block extra"><p>fallback</p></div>',
				'marked'              => true,
			),
			array(
				'test_condition_name' => '旧クラス名の後にタブと追加クラス => else ブロックと同じ目印を付ける',
				'html'                => "<div class=\"wp-block-vk-blocks-dynamic-if-else\tvk-dynamic-if-else-block\"><p>fallback</p></div>",
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名の後に LF と追加クラス => else ブロックと同じ目印を付ける',
				'html'                => "<div class=\"vk-dynamic-if-else-block\nextra\"><p>fallback</p></div>",
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名の後に FF と追加クラス => else ブロックと同じ目印を付ける',
				'html'                => "<div class=\"vk-dynamic-if-else-block\fextra\"><p>fallback</p></div>",
				'marked'              => true,
			),
			array(
				'test_condition_name' => '旧クラス名の後に CR と追加クラス => else ブロックと同じ目印を付ける',
				'html'                => "<div class=\"wp-block-vk-blocks-dynamic-if-else\rextra\"><p>fallback</p></div>",
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名に文字が続く別のクラス名 => そのまま',
				'html'                => '<div class="vk-dynamic-if-else-block-note"><p>authored</p></div>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名に __label が続くクラス名 => そのまま',
				'html'                => '<div class="vk-dynamic-if-else-block__label"><span>Else</span></div>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => '旧クラス名に __content が続くクラス名 => そのまま',
				'html'                => '<div class="wp-block-vk-blocks-dynamic-if-else__content"><p>authored</p></div>',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名の直後に垂直タブ（HTML の空白ではない） => そのまま',
				'html'                => "<div class=\"vk-dynamic-if-else-block\vextra\"><p>authored</p></div>",
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠の class 属性の後に別の属性 => else ブロックと同じ目印を付ける',
				'html'                => '<div class="vk-dynamic-if-else-block" id="fallback"><p>fallback</p></div>',
				'marked'              => true,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名の直後で終わる => そのまま',
				'html'                => '<div class="vk-dynamic-if-else-block',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠のクラス名の後に追加クラスが続き、閉じ引用符が無い => そのまま',
				'html'                => '<div class="vk-dynamic-if-else-block other',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠の class 属性は閉じているが、開始タグの > が無い => そのまま',
				'html'                => '<div class="vk-dynamic-if-else-block"',
				'marked'              => false,
			),
			array(
				'test_condition_name' => 'else の外枠の開始タグの > が無いまま、次のタグが続く => そのまま',
				'html'                => "<div class=\"vk-dynamic-if-else-block\"\n<p>authored</p>",
				'marked'              => false,
			),
		);
		// Start-tag forms for both wrapper classes. / 両方の外枠クラスで開始タグの形を列挙する。
		$wrapper_cases = array(
			'属性なし' => array( '">', true ),
			'空白の後にタグ終端' => array( '" >', true ),
			'自己終了' => array( '"/>', true ),
			'空白付き自己終了' => array( '" />', true ),
			'値なし属性' => array( '" hidden>', true ),
			'値なし属性3個' => array( '" hidden inert itemscope>', true ),
			'二重引用符' => array( '" title="a">', true ),
			'単一引用符' => array( '" title=\'a\'>', true ),
			'引用符なし' => array( '" title=a>', true ),
			'空の二重引用符' => array( '" title="">', true ),
			'空の単一引用符' => array( '" title=\'\'>', true ),
			'等号の前後に空白' => array( "\" title \t=\n \"a\">", true ),
			'混在する属性3個' => array( '" title="a" id=\'b\' data-x=c>', true ),
			'タブ区切り' => array( "\"\ttitle=\"a\"\tid='b'>", true ),
			'LF区切り' => array( "\"\ntitle=\"a\"\nid=b>", true ),
			'FF区切り' => array( "\"\ftitle=\"a\">", true ),
			'CR区切り' => array( "\"\rtitle=\"a\">", true ),
			'二重引用符と自己終了' => array( '" title="a"/>', true ),
			'単一引用符と自己終了' => array( '" title=\'a\' />', true ),
			'引用符なしと自己終了' => array( '" title=a/>', true ),
			'値なし属性と自己終了' => array( '" hidden/>', true ),
			'引用符なしのスラッシュ' => array( '" title=a/b>', true ),
			'二重引用符の中に単一引用符' => array( '" title="a\'b">', true ),
			'単一引用符の中に二重引用符' => array( '" title=\'a"b\'>', true ),
			'二重引用符が閉じていない' => array( '" title="a>', false ),
			'単一引用符が閉じていない' => array( '" title=\'a>', false ),
			'二重引用符が末尾で閉じていない' => array( '" title="a', false ),
			'単一引用符が末尾で閉じていない' => array( '" title=\'a', false ),
			'引用符なしの値の後にタグ終端がない' => array( '" title=a', false ),
			'等号の後に値がない' => array( '" title=>', false ),
			'等号で文字列が終わる' => array( '" title=', false ),
			'classの後に区切りがない' => array( '"title="a">', false ),
			'二重引用符属性の後に区切りがない' => array( '" title="a"id=b>', false ),
			'単一引用符属性の後に区切りがない' => array( '" title=\'a\'id=b>', false ),
			'引用符なしの値に等号' => array( '" title=a=id=b>', false ),
			'引用符なしの値に二重引用符' => array( '" title=a"b>', false ),
			'引用符なしの値に単一引用符' => array( '" title=a\'b>', false ),
			'引用符なしの値にバッククォート' => array( '" title=a`b>', false ),
			'属性名に引用符' => array( '" ti"tle=a>', false ),
			'属性名の先頭に等号' => array( '" =a>', false ),
			'属性の前にスラッシュ' => array( '" / hidden>', false ),
			'スラッシュの後に空白' => array( '" / >', false ),
			'閉じ引用符の後にタグ終端がない' => array( '" title="a"', false ),
			'値なし属性の後にタグ終端がない' => array( '" hidden', false ),
			'属性名の途中に次のタグ' => array( '" tit<p>x</p>', false ),
			'引用符なしの値に次のタグ' => array( '" title=a<p>x</p>', false ),
			'閉じ引用符の後に次のタグ' => array( '" title="a"<p>x</p>', false ),
			'classの後に次のタグ' => array( '" <p>x</p>', false ),
			'クラス名の直後で文字列が終わる' => array( '', false ),
			'クラス名の直後がLFで文字列が終わる' => array( "\n", false ),
			'クラス名の後の空白でclassが閉じる' => array( ' ">', true ),
			'クラス名の後のLFでclassが閉じる' => array( "\n\">", true ),
			'追加クラスに小なり記号' => array( ' other<x">', false ),
			'追加クラスに大なり記号' => array( ' other>x">', false ),
			'追加クラスの後の引用符がない' => array( "\nother", false ),
			'クラス名の直後が文字' => array( '-other">', false ),
			'クラス名の直後が垂直タブ' => array( "\vother\">", false ),
			'属性区切りが垂直タブ' => array( "\"\vhidden>", false ),
			'二重引用符の中に大なり記号' => array( '" title="a>b">', true ),
			'二重引用符が閉じず値に大なり記号' => array( '" title="a>b>', false ),
			'二重引用符の中に小なり記号' => array( '" title="a<b">', true ),
			'二重引用符が閉じず値に小なり記号' => array( '" title="a<b>', false ),
			'二重引用符の中に等号' => array( '" title="a=b">', true ),
			'二重引用符が閉じず値に等号' => array( '" title="a=b>', false ),
			'二重引用符の中に小なり大なり等号' => array( '" title="a<>b=c">', true ),
			'二重引用符が閉じず値に小なり大なり等号' => array( '" title="a<>b=c>', false ),
			'単一引用符の中に大なり記号' => array( '" title=\'a>b\'>', true ),
			'単一引用符が閉じず値に大なり記号' => array( '" title=\'a>b>', false ),
			'単一引用符の中に小なり記号' => array( '" title=\'a<b\'>', true ),
			'単一引用符が閉じず値に小なり記号' => array( '" title=\'a<b>', false ),
			'単一引用符の中に等号' => array( '" title=\'a=b\'>', true ),
			'単一引用符が閉じず値に等号' => array( '" title=\'a=b>', false ),
			'単一引用符の中に小なり大なり等号' => array( '" title=\'a<>b=c\'>', true ),
			'単一引用符が閉じず値に小なり大なり等号' => array( '" title=\'a<>b=c>', false ),
			'属性1個・二重引用符・タグ終端あり' => array( '" data-0="v">', true ),
			'属性1個・二重引用符・タグ終端なし' => array( '" data-0="v"', false ),
			'属性1個・二重引用符・最後の引用符なし' => array( '" data-0="v>', false ),
			'属性1個・単一引用符・タグ終端あり' => array( '" data-0=\'v\'>', true ),
			'属性1個・単一引用符・タグ終端なし' => array( '" data-0=\'v\'', false ),
			'属性1個・単一引用符・最後の引用符なし' => array( '" data-0=\'v>', false ),
			'属性1個・引用符なし・タグ終端あり' => array( '" data-0=v>', true ),
			'属性1個・引用符なし・タグ終端なし' => array( '" data-0=v', false ),
			'属性2個・二重引用符・タグ終端あり' => array( '" data-0="v" data-1="v">', true ),
			'属性2個・二重引用符・タグ終端なし' => array( '" data-0="v" data-1="v"', false ),
			'属性2個・二重引用符・最後の引用符なし' => array( '" data-0="v" data-1="v>', false ),
			'属性2個・単一引用符・タグ終端あり' => array( '" data-0=\'v\' data-1=\'v\'>', true ),
			'属性2個・単一引用符・タグ終端なし' => array( '" data-0=\'v\' data-1=\'v\'', false ),
			'属性2個・単一引用符・最後の引用符なし' => array( '" data-0=\'v\' data-1=\'v>', false ),
			'属性2個・引用符なし・タグ終端あり' => array( '" data-0=v data-1=v>', true ),
			'属性2個・引用符なし・タグ終端なし' => array( '" data-0=v data-1=v', false ),
			'属性3個・二重引用符・タグ終端あり' => array( '" data-0="v" data-1="v" data-2="v">', true ),
			'属性3個・二重引用符・タグ終端なし' => array( '" data-0="v" data-1="v" data-2="v"', false ),
			'属性3個・二重引用符・最後の引用符なし' => array( '" data-0="v" data-1="v" data-2="v>', false ),
			'属性3個・単一引用符・タグ終端あり' => array( '" data-0=\'v\' data-1=\'v\' data-2=\'v\'>', true ),
			'属性3個・単一引用符・タグ終端なし' => array( '" data-0=\'v\' data-1=\'v\' data-2=\'v\'', false ),
			'属性3個・単一引用符・最後の引用符なし' => array( '" data-0=\'v\' data-1=\'v\' data-2=\'v>', false ),
			'属性3個・引用符なし・タグ終端あり' => array( '" data-0=v data-1=v data-2=v>', true ),
			'属性3個・引用符なし・タグ終端なし' => array( '" data-0=v data-1=v data-2=v', false ),
		);
		foreach ( array( 'vk-dynamic-if-else-block', 'wp-block-vk-blocks-dynamic-if-else' ) as $class_name ) {
			foreach ( $wrapper_cases as $name => $case ) {
				$test_cases[] = array( $class_name . ' / ' . $name, '<div class="' . $class_name . $case[0], $case[1] );
			}
			$test_cases[] = array( 'classが先頭の属性ではない / ' . $class_name, '<div id="a" class="' . $class_name . '">', false );
			$test_cases[] = array( '大文字のDIV / ' . $class_name, '<DIV class="' . $class_name . '">', false );
			$test_cases[] = array( 'classが単一引用符 / ' . $class_name, "<div class='" . $class_name . "'>", false );
		}
		return $test_cases;
	}

	/**
	 * Check Custom HTML start tags. / Custom HTML の開始タグを確認する。
	 *
	 * @dataProvider provide_html_else_start_tags
	 * @param string $test_condition_name Case label. / ケース名。
	 * @param string $html Custom HTML. / Custom HTML。
	 * @param bool   $marked Whether to mark the wrapper. / 外枠に目印を付けるか。
	 */
	public function test_vk_dynamic_if_block_mark_html_else_content_passthrough( $test_condition_name, $html, $marked ) {
		// Record each Custom HTML result just before this plugin's filter. / このプラグインのフィルターの直前の Custom HTML ブロックの出力を記録する。
		$observed = array();
		$observe = static function ( $content ) use ( &$observed ) {
			$observed[] = $content;
			return $content;
		};
		add_filter( 'render_block_core/html', $observe, PHP_INT_MAX - 1 );
		try {
			$observed = array();
			$output = do_blocks( $this->build_saved_html_block( $html ) );
			$this->assertCount( 1, $observed, $test_condition_name );
			$expected = $marked ? vk_dynamic_if_block_mark_else_content( $observed[0] ) : $observed[0];
			$this->assertSame( $expected, $output, $test_condition_name );
			// Call it directly with and without a line break after the content. / 中身の後の改行の有無それぞれで、直接呼び出して確かめる。
			foreach ( array( '' => '（直接呼び出し）', "\n" => '（改行付きで直接呼び出し）' ) as $suffix => $label ) {
				$direct_html = $html . $suffix;
				$this->assertSame( $marked ? vk_dynamic_if_block_mark_else_content( $direct_html ) : $direct_html, vk_dynamic_if_block_mark_html_else_content( $direct_html ), $test_condition_name . $label );
			}
			$this->assertSame( array( 'kept' ), vk_dynamic_if_block_mark_html_else_content( array( 'kept' ) ), '文字列以外 => そのまま' );
		} finally {
			remove_filter( 'render_block_core/html', $observe, PHP_INT_MAX - 1 );
		}
	}

	/**
	 * Render Custom HTML with comments before an else wrapper. / else の外枠の前にコメントがある Custom HTML ブロックを描画する。
	 */
	public function test_vk_dynamic_if_block_mark_html_else_content_after_comments() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$test_cases = array(
			array(
				'test_condition_name' => 'コメントの後に else の外枠がある場合 => 成立で本文・不成立で else',
				'html'                => '<!-- note --><div class="vk-dynamic-if-else-block"><p>fallback</p></div>',
				'expected_matched'    => "<p>main</p>\n",
				'expected_unmatched'  => "<!-- note --><div class=\"vk-dynamic-if-else-block\"><p>fallback</p></div>\n",
			),
			array(
				'test_condition_name' => '複数のコメントと空白の後に旧クラス名の外枠がある場合 => 成立で本文・不成立で else',
				'html'                => "<!-- first -->\n<!-- second --> <div class=\"wp-block-vk-blocks-dynamic-if-else\"><p>fallback</p></div>",
				'expected_matched'    => "<p>main</p>\n",
				'expected_unmatched'  => "<!-- first -->\n<!-- second --> <div class=\"wp-block-vk-blocks-dynamic-if-else\"><p>fallback</p></div>\n",
			),
			array(
				'test_condition_name' => 'コメントとテキストの後に else の外枠がある場合 => 本文として表示',
				'html'                => '<!-- note -->intro <div class="vk-dynamic-if-else-block"><p>authored</p></div>',
				'expected_matched'    => "<p>main</p>\n<!-- note -->intro <div class=\"vk-dynamic-if-else-block\"><p>authored</p></div>\n",
				'expected_unmatched'  => '',
			),
		);
		foreach ( $test_cases as $case ) {
			foreach ( array( 'conditions', 'legacy', 'request' ) as $mode ) {
				foreach ( array( true, false ) as $matches ) {
					// Place the Custom HTML block right after the main content. / 本文の直後に Custom HTML ブロックを置く。
					$markup = $this->build_saved_block( $this->build_attributes( $matches, $mode ), '<p>main</p>' . $this->build_saved_html_block( $case['html'] ) );
					$expected = $matches ? $case['expected_matched'] : $case['expected_unmatched'];
					$name = sprintf( '%s %s 条件%d', $case['test_condition_name'], $mode, $matches );
					wp_cache_flush();
					// Render twice to include the cached judgement. / キャッシュ経由の判定も含めて2回描画する。
					foreach ( array( 1, 2 ) as $pass ) {
						$output = do_blocks( $markup );
						$this->assertSame( $expected, $output, $name . ' ' . $pass );
						$this->assertStringNotContainsString( 'vk-dynamic-if-render-', $output, $name );
						$this->assertStringNotContainsString( 'data-vk-dynamic-if-else', $output, $name );
					}
				}
			}
		}
	}

	/**
	 * Return the same marker within a request and a new one per request start time. / 同じリクエストでは同じ目印、開始時刻が変わると新しい目印を返す。
	 */
	public function test_vk_dynamic_if_block_get_else_marker() {
		$original_time = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
		$test_cases = array(
			array(
				'test_condition_name' => '1つ目の開始時刻 => 新しい目印',
				'request_time'        => 1700000000.25,
			),
			array(
				'test_condition_name' => '2つ目の開始時刻 => 新しい目印',
				'request_time'        => 1700000001.5,
			),
			array(
				'test_condition_name' => '開始時刻なし => 新しい目印',
				'request_time'        => null,
			),
		);
		$markers = array();
		$attributes = array();
		try {
			foreach ( $test_cases as $case ) {
				$this->set_request_time( $case['request_time'] );
				$marker = vk_dynamic_if_block_get_else_marker();
				$attribute = vk_dynamic_if_block_get_else_attribute();
				$this->assertSame( $marker, vk_dynamic_if_block_get_else_marker(), $case['test_condition_name'] . '（同じリクエストの2回目）' );
				$this->assertSame( $attribute, vk_dynamic_if_block_get_else_attribute(), $case['test_condition_name'] . '（同じリクエストの2回目の属性）' );
				$this->assertMatchesRegularExpression( '/^<!-- vk-dynamic-if-render-[0-9a-f]{32} -->$/', $marker, $case['test_condition_name'] . '（目印の形式）' );
				$this->assertSame( ' data-vk-dynamic-if-else="' . hash( 'sha256', $marker ) . '"', $attribute, $case['test_condition_name'] . '（属性の値）' );
				$this->assertNotContains( $marker, $markers, $case['test_condition_name'] . '（前の目印と異なる）' );
				$this->assertNotContains( $attribute, $attributes, $case['test_condition_name'] . '（前の属性と異なる）' );
				$markers[] = $marker;
				$attributes[] = $attribute;
			}
		} finally {
			$this->set_request_time( $original_time );
		}
	}

	/**
	 * Keep an earlier marker and attribute as part of the main content. / 以前の目印と属性は本文の一部のまま扱う。
	 */
	public function test_vk_dynamic_if_block_render_other_request_marker() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$original_time = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
		$else_output = '<div class="vk-dynamic-if-else-block"><div class="vk-dynamic-if-else-block__content"><p>fallback</p></div></div>';
		try {
			// Marker and attribute at an earlier start time. / 以前の開始時刻の目印と属性。
			$this->set_request_time( 1700000000.25 );
			$other_marker = vk_dynamic_if_block_get_else_marker();
			$other_attribute = vk_dynamic_if_block_get_else_attribute();
			// The current marker differs from the earlier one. / 現在の目印は以前のものと異なる。
			$this->set_request_time( 1700000001.5 );
			$this->assertNotSame( $other_marker, vk_dynamic_if_block_get_else_marker() );
			$html = $other_marker . '<p' . $other_attribute . '>stale</p>';
			foreach ( array( 'conditions', 'legacy', 'request' ) as $mode ) {
				foreach ( array( true, false ) as $matches ) {
					$attributes = $this->build_attributes( $matches, $mode );
					$markup = $this->build_saved_block( $attributes, '<p>main</p>' . $this->build_saved_html_block( $html ), '<p>fallback</p>' );
					$expected = $matches ? "<p>main</p>\n" . $html . "\n" : $else_output;
					wp_cache_flush();
					foreach ( array( 1, 2 ) as $pass ) {
						$this->assertSame( $expected, do_blocks( $markup ), $mode . ' 条件' . (int) $matches . ' 別のリクエストの目印を含む本文 ' . $pass );
					}
				}
			}
		} finally {
			$this->set_request_time( $original_time );
		}
	}
}
