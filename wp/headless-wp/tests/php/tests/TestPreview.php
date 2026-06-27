<?php
/**
 * Tests covering the preview functionality
 *
 * @package HeadlessWP
 */

namespace HeadlessWP\Tests;

use DateTime;
use HeadlessWP\Preview\PreviewLink;
use HeadlessWP\Preview\PreviewToken;
use WP_UnitTestCase;

/**
 * Covers the test for the Preview functionality
 */
class TestPreview extends WP_UnitTestCase {

	/**
	 * The PreviewLink class parser
	 *
	 * @var PreviewLink
	 */
	protected $preview;

	/**
	 * wp_rewrite class
	 *
	 * @var \WP_Rewrite
	 */
	protected $wp_rewrite;

	/**
	 * Sets up the Test class
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->preview = new PreviewLink();
		$this->preview->register();

		/**
		 * The rewrite class
		 *
		 * @var \WP_Rewrite $wp_rewrite
		 */
		global $wp_rewrite;

		$this->wp_rewrite = $wp_rewrite;

		/**
		 * Change the permalink structure
		 */
		$this->wp_rewrite->init();
		$this->wp_rewrite->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Tests if previwes handling can be disable
	 *
	 * @return void
	 */
	public function test_should_handle_preview() {
		$this->assertTrue( $this->preview->should_handle_preview() );

		add_filter( 'tenup_headless_wp_previews_enabled', '__return_false' );

		$this->assertFalse( $this->preview->should_handle_preview() );

		remove_filter( 'tenup_headless_wp_previews_enabled', '__return_false' );
	}

	/**
	 * Tests handle_preview
	 *
	 * @return void
	 */
	public function test_handle_review() {
		// it should not change the template if not in preview context
		$this->assertEquals( $this->preview->handle_preview( 'index.php' ), 'index.php' );

		// todo simulate a preview action
	}


	/**
	 * Tests the preview token generation
	 *
	 * @return void
	 */
	public function test_preview_token_generation() {
		$token = PreviewToken::generate( [ 'type' => 'test_token' ] );

		$payload = (array) PreviewToken::get_payload_from_token( $token );

		$this->assertEquals( $payload['type'], 'test_token' );
	}

	/**
	 * Tests that the preview token TTL is configurable.
	 *
	 * @return void
	 */
	public function test_preview_token_ttl_filter() {
		// By default the token expires 5 minutes after it is issued.
		$default_token   = PreviewToken::generate( [ 'type' => 'preview' ] );
		$default_payload = (array) PreviewToken::get_payload_from_token( $default_token );

		$this->assertEqualsWithDelta(
			5 * MINUTE_IN_SECONDS,
			$default_payload['exp'] - $default_payload['iat'],
			2
		);

		// A custom TTL passed to generate() is honored.
		$custom_token   = PreviewToken::generate( [ 'type' => 'preview' ], HOUR_IN_SECONDS );
		$custom_payload = (array) PreviewToken::get_payload_from_token( $custom_token );

		$this->assertEqualsWithDelta(
			HOUR_IN_SECONDS,
			$custom_payload['exp'] - $custom_payload['iat'],
			2
		);

		// A non-positive or invalid TTL falls back to the default.
		$invalid_token   = PreviewToken::generate( [ 'type' => 'preview' ], 0 );
		$invalid_payload = (array) PreviewToken::get_payload_from_token( $invalid_token );

		$this->assertEqualsWithDelta(
			5 * MINUTE_IN_SECONDS,
			$invalid_payload['exp'] - $invalid_payload['iat'],
			2
		);

		// The filter resolves to the default value...
		$this->assertEquals(
			5 * MINUTE_IN_SECONDS,
			apply_filters( 'tenup_headless_wp_preview_token_ttl', 5 * MINUTE_IN_SECONDS, 1, 'post' )
		);

		// ...and can be overridden.
		add_filter( 'tenup_headless_wp_preview_token_ttl', fn() => HOUR_IN_SECONDS );

		$this->assertEquals(
			HOUR_IN_SECONDS,
			apply_filters( 'tenup_headless_wp_preview_token_ttl', 5 * MINUTE_IN_SECONDS, 1, 'post' )
		);

		remove_all_filters( 'tenup_headless_wp_preview_token_ttl' );
	}

	/**
	 * Tests getting the token payload
	 *
	 * @return void
	 */
	public function test_get_payload_from_token() {
		$token = PreviewToken::generate( [ 'type' => 'test_token' ] );

		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";

		$payload = (array) PreviewToken::get_payload_from_token();

		$this->assertEquals( $payload['type'], 'test_token' );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = "Bearer $token";

		$payload = (array) PreviewToken::get_payload_from_token();

		$this->assertEquals( $payload['type'], 'test_token' );

		unset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
	}

	/**
	 * Tests getting the token payload from alternative header
	 *
	 * @return void
	 */
	public function test_get_payload_from_token_alternative_header() {
		$token = PreviewToken::generate( [ 'type' => 'test_token' ] );

		$_SERVER['HTTP_X_HEADSTARTWP_AUTHORIZATION'] = "Bearer $token";

		$payload = (array) PreviewToken::get_payload_from_token();

		$this->assertEquals( $payload['type'], 'test_token' );

		unset( $_SERVER['HTTP_X_HEADSTARTWP_AUTHORIZATION'] );
	}

	/**
	 * Tests draft posts links are not plain permalinks
	 *
	 * @return void
	 */
	public function test_draft_posts_permalink() {
		$draft = $this->factory()->post->create_and_get(
			[
				'post_title'   => 'Draft Post',
				'post_status'  => 'draft',
				'post_content' => 'draf post',
				'post_type'    => 'post',
			]
		);

		// simulate a REST request
		$token = PreviewToken::generate(
			[
				'type'    => 'preview',
				'post_id' => $draft->ID,
			]
		);

		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";

		$this->assertEquals( 'http://localhost:8889/draft-post/', $this->preview->get_draft_permalink( $draft ) );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		// without authorization it shouldn't modify permalink
		$this->assertEquals(
			'',
			$this->preview->get_draft_permalink( $draft ),
			'without authorization it should return an empty string'
		);
	}

	/**
	 * Tests draft posts links are not plain permalinks
	 *
	 * @return void
	 */
	public function test_draft_posts_permalink_with_date() {
		$this->wp_rewrite->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );

		$draft = $this->factory()->post->create_and_get(
			[
				'post_title'   => 'Draft Post',
				'post_status'  => 'draft',
				'post_content' => 'draf post',
				'post_type'    => 'post',
			]
		);

		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', $draft->post_date );

		// simulate a REST request
		$token = PreviewToken::generate(
			[
				'type'    => 'preview',
				'post_id' => $draft->ID,
			]
		);

		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";

		$this->assertEquals( "http://localhost:8889/{$date->format('Y/m/d')}/draft-post/", $this->preview->get_draft_permalink( $draft ) );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		$this->wp_rewrite->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Tests draft pages links are not plain permalinks
	 *
	 * @return void
	 */
	public function test_draft_pages_permalink() {
		$draft = $this->factory()->post->create_and_get(
			[
				'post_title'   => 'Draft Page',
				'post_status'  => 'draft',
				'post_content' => 'draf Page',
				'post_type'    => 'page',
			]
		);

		// simulate a REST request
		$token = PreviewToken::generate(
			[
				'type'    => 'preview',
				'post_id' => $draft->ID,
			]
		);

		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";

		$this->assertEquals( 'http://localhost:8889/draft-page/', $this->preview->get_draft_permalink( $draft ) );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		$this->assertEquals(
			'',
			$this->preview->get_draft_permalink( $draft ),
			'without authorization it should return an empty string'
		);
	}

	/**
	 * Tests draft cpts are not plain permalinks
	 *
	 * @return void
	 */
	public function test_draft_cpt_permalink() {
		register_post_type( 'book', [] );

		$draft = $this->factory()->post->create_and_get(
			[
				'post_title'   => 'Draft Book',
				'post_status'  => 'draft',
				'post_content' => 'draf book',
				'post_type'    => 'book',
			]
		);

		// simulate a REST request
		$token = PreviewToken::generate(
			[
				'type'    => 'preview',
				'post_id' => $draft->ID,
			]
		);

		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";

		$this->assertEquals( 'http://localhost:8889/book/draft-book/', $this->preview->get_draft_permalink( $draft ) );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		$this->assertEquals(
			'',
			$this->preview->get_draft_permalink( $draft ),
			'without authorization it should return an empty string'
		);
	}

	/**
	 * Tests draft cpts with custom rewrite rules are not plain permalinks
	 *
	 * @return void
	 */
	public function test_draft_cpt_custom_permalink() {
		register_post_type( 'news', [] );
		register_taxonomy_for_object_type( 'category', 'news' );

		$category = $this->factory()->term->create_and_get(
			[
				'taxonomy' => 'category',
			]
		);

		$draft = $this->factory()->post->create_and_get(
			[
				'post_title'    => 'Draft new',
				'post_status'   => 'draft',
				'post_content'  => 'draf new',
				'post_type'     => 'news',
				'post_category' => [ $category->term_id ],
			]
		);

		add_filter(
			'post_type_link',
			function ( $post_link, $post ) {
				if ( 'news' !== $post->post_type ) {
					return $post_link;
				}

				$post_name = empty( $post->post_name ) ? '%postname%' : $post->post_name;

				$fallback = esc_url( home_url( sprintf( 'newsroom/%s', $post_name ) ) );

				$news_types = wp_get_post_terms( $post->ID, 'category', [ 'fields' => 'slugs' ] );

				if (
				is_wp_error( $news_types ) ||
				! is_array( $news_types ) ||
				! count( $news_types ) > 0
				) {
					return $fallback;
				}

				return esc_url( home_url( sprintf( 'newsroom/%s/%s', $news_types[0], $post_name ) ) );
			},
			10,
			2
		);

		// simulate a REST request
		$token = PreviewToken::generate(
			[
				'type'    => 'preview',
				'post_id' => $draft->ID,
			]
		);

		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";

		$this->assertEquals( "http://localhost:8889/newsroom/$category->slug/draft-new", $this->preview->get_draft_permalink( $draft ) );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );
	}
}
