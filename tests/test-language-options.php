<?php
/**
 * Tests for cached language choices. / 言語の選択肢のキャッシュを検証する。
 *
 * @package vk-dynamic-if-block
 */
class VkDynamicIfBlockLanguageOptionsTest extends WP_UnitTestCase {

	/**
	 * Verify choices, HTTP request counts and fallback behavior.
	 * 選択肢、通信回数、失敗時の固定項目への復帰を検証する。
	 *
	 * @return void
	 */
	public function test_vk_dynamic_if_block_prepare_language_options() {
		$cache_key = 'vk_dynamic_if_block_languages';
		$defaults  = array(
			array( 'label' => __( 'Unspecified', 'vk-dynamic-if-block' ), 'value' => '' ),
			array( 'label' => 'English (United States)', 'value' => 'en_US' ),
		);
		$languages = array(
			array( 'native_name' => '日本語', 'language' => 'ja' ),
			array( 'native_name' => 'Français', 'language' => 'fr_FR' ),
		);

		// Keep the expected choices explicit, including their order.
		// 並び順も含めて期待する選択肢を明記する。
		$cases = array(
			array(
				'test_condition_name' => '2言語を取得すると2回目は保存済みの一覧を使用',
				'body'                => wp_json_encode( array( 'translations' => $languages ) ),
				'expected'            => array_merge( $defaults, array(
					array( 'label' => '日本語', 'value' => 'ja' ),
					array( 'label' => 'Français', 'value' => 'fr_FR' ),
				) ),
				'expected_requests'   => 1,
			),
			array(
				'test_condition_name' => '1言語の応答も保存して再利用',
				'body'                => wp_json_encode( array( 'translations' => array( $languages[1] ) ) ),
				'expected'            => array_merge( $defaults, array( array( 'label' => 'Français', 'value' => 'fr_FR' ) ) ),
				'expected_requests'   => 1,
			),
			array(
				'test_condition_name' => '空の一覧も保存して固定の2件を返す',
				'body'                => '{"translations":[]}',
				'expected_requests'   => 1,
			),
			array(
				'test_condition_name' => '通信エラーも短時間保存して固定の2件を返す',
				'error'               => true,
				'expected_requests'   => 1,
				'expected_ttl'        => 15 * MINUTE_IN_SECONDS,
			),
			array(
				'test_condition_name' => 'HTTPエラーも短時間保存して固定の2件を返す',
				'code'                => 503,
				'body'                => wp_json_encode( array( 'translations' => $languages ) ),
				'expected_requests'   => 1,
				'expected_ttl'        => 15 * MINUTE_IN_SECONDS,
			),
			array( 'test_condition_name' => '空の応答では固定の2件', 'body' => '', 'expected_requests' => 1, 'expected_ttl' => 15 * MINUTE_IN_SECONDS ),
			array( 'test_condition_name' => '壊れたJSONでは固定の2件', 'body' => '{', 'expected_requests' => 1, 'expected_ttl' => 15 * MINUTE_IN_SECONDS ),
			array( 'test_condition_name' => '一覧が文字列の応答では固定の2件', 'body' => '{"translations":"broken"}', 'expected_requests' => 1, 'expected_ttl' => 15 * MINUTE_IN_SECONDS ),
			array( 'test_condition_name' => '応答の項目が不正なら固定の2件', 'body' => '{"translations":[{"language":"ja"}]}', 'expected_requests' => 1, 'expected_ttl' => 15 * MINUTE_IN_SECONDS ),
			array(
				'test_condition_name' => '失敗の保存期間後は成功した一覧を3時間保存して再利用',
				'error'               => true,
				'recover'             => true,
				'expected_ttl'        => 15 * MINUTE_IN_SECONDS,
				'expected_requests'   => 1,
			),
			array( 'test_condition_name' => '保存値が文字列なら通信せず固定の2件', 'cache' => 'broken', 'expected_requests' => 0 ),
			array( 'test_condition_name' => '保存値の項目が文字列なら固定の2件', 'cache' => array( 'broken' ), 'expected_requests' => 0 ),
			array( 'test_condition_name' => '保存値の表示名が配列なら固定の2件', 'cache' => array( array( 'native_name' => array(), 'language' => 'ja' ) ), 'expected_requests' => 0 ),
			array( 'test_condition_name' => '保存値に値が欠けていたら固定の2件', 'cache' => array( array( 'native_name' => '日本語' ) ), 'expected_requests' => 0 ),
		);

		foreach ( $cases as $case ) {
			delete_site_transient( $cache_key );
			if ( isset( $case['cache'] ) ) {
				set_site_transient( $cache_key, $case['cache'], HOUR_IN_SECONDS );
			}
			$requests = 0;
			$recover  = false;
			/**
			 * Stub all HTTP requests and count calls to the language endpoint.
			 * 全通信を差し替え、言語一覧への問い合わせだけ数える。
			 *
			 * @param mixed  $preempt Existing short-circuit value. / 既存の差し替え値。
			 * @param array  $args Request arguments. / リクエスト引数。
			 * @param string $url Request URL. / 通信先。
			 * @return array|WP_Error Stubbed response. / テスト用の応答。
			 */
			$stub = function ( $preempt, $args, $url ) use ( &$requests, &$recover, $case, $languages ) {
				if ( 'https://api.wordpress.org/translations/core/1.0/' !== $url ) {
					return new WP_Error( 'unexpected_request', 'Unexpected HTTP request.' );
				}
				++$requests;
				if ( $recover ) {
					return array(
						'response' => array( 'code' => 200 ),
						'body'     => wp_json_encode( array( 'translations' => $languages ) ),
					);
				}
				if ( ! empty( $case['error'] ) ) {
					return new WP_Error( 'http_request_failed', 'Network unavailable.' );
				}
				return array(
					'response' => array( 'code' => isset( $case['code'] ) ? $case['code'] : 200 ),
					'body'     => isset( $case['body'] ) ? $case['body'] : '',
				);
			};
			add_filter( 'pre_http_request', $stub, 10, 3 );
			try {
				// Call twice to check both a cache miss and the following access.
				// 2回呼び、未保存時と次の呼び出しを検証する。
				$expected = isset( $case['expected'] ) ? $case['expected'] : $defaults;
				$this->assertSame( $expected, vk_dynamic_if_block_prepare_language_options(), $case['test_condition_name'] );
				$this->assertSame( $expected, vk_dynamic_if_block_prepare_language_options(), $case['test_condition_name'] );
				$this->assertSame( $case['expected_requests'], $requests, $case['test_condition_name'] );
				if ( ! isset( $case['cache'] ) ) {
					$ttl    = isset( $case['expected_ttl'] ) ? $case['expected_ttl'] : 3 * HOUR_IN_SECONDS;
					$failed = 15 * MINUTE_IN_SECONDS === $ttl;
					$this->assertEqualsWithDelta( time() + $ttl, get_site_option( '_site_transient_timeout_' . $cache_key ), 5, $case['test_condition_name'] );
					$this->assertSame( $failed ? array() : json_decode( $case['body'], true )['translations'], get_site_transient( $cache_key ), $case['test_condition_name'] );
				}
				if ( ! empty( $case['recover'] ) ) {
					// Simulate expiry, then verify recovery and subsequent cache reuse.
					// 保存期間の終了を再現し、再取得とその後の保存値の再利用を検証する。
					delete_site_transient( $cache_key );
					$recover = true;
					$expected = array_merge( $defaults, array(
						array( 'label' => '日本語', 'value' => 'ja' ),
						array( 'label' => 'Français', 'value' => 'fr_FR' ),
					) );
					$this->assertSame( $expected, vk_dynamic_if_block_prepare_language_options(), $case['test_condition_name'] );
					$this->assertSame( $expected, vk_dynamic_if_block_prepare_language_options(), $case['test_condition_name'] );
					$this->assertSame( 2, $requests, $case['test_condition_name'] );
					$this->assertSame( $languages, get_site_transient( $cache_key ), $case['test_condition_name'] );
					$this->assertEqualsWithDelta( time() + 3 * HOUR_IN_SECONDS, get_site_option( '_site_transient_timeout_' . $cache_key ), 5, $case['test_condition_name'] );
				}
			} finally {
				// Do not leave the stub or cache for other tests.
				// 他のテストへ通信の差し替えと保存値を残さない。
				remove_filter( 'pre_http_request', $stub, 10 );
				delete_site_transient( $cache_key );
			}
		}
	}
}
