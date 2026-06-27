<?php
/**
 * preview template file
 *
 * @package HeadlessWP
 */

use HeadlessWP\Plugin;
use HeadlessWP\Preview\PreviewToken;

$preview_post = get_post( get_the_ID() );

$is_revision = 'publish' === $preview_post->post_status;
$post_id     = $preview_post->ID;
$post_type   = get_post_type( $preview_post->ID );

/**
 * Filters the time-to-live (in seconds) for the preview JWT token.
 *
 * IMPORTANT: This only controls the expiry of the WordPress-generated JWT. The frontend
 * (Next.js) also stores this token in a cookie whose own maxAge defaults to 5 minutes. To
 * actually extend preview sessions you MUST also set the matching `preview.ttl` option in
 * your headstartwp.config.js to the same value. The effective preview lifetime is the
 * smaller of the two.
 *
 * @param int    $ttl       The token lifetime in seconds. Default 5 minutes (300).
 * @param int    $post_id   The post being previewed.
 * @param string $post_type The post type being previewed.
 */
$ttl = apply_filters( 'tenup_headless_wp_preview_token_ttl', 5 * MINUTE_IN_SECONDS, $post_id, $post_type );

$token = PreviewToken::generate(
	[
		'type'      => 'preview',
		'post_type' => $post_type,
		'post_id'   => $post_id,
	],
	$ttl
);

$locale = Plugin::get_site_locale();

if ( function_exists( 'pll_get_post_language' ) ) {
	$locale = pll_get_post_language( $post_id, 'slug' );
}

$preview_url = sprintf(
	'%sapi/preview?post_id=%d&post_type=%s&is_revision=%s&token=%s&locale=%s',
	trailingslashit( Plugin::get_non_localized_headless_url() ),
	$post_id,
	$post_type,
	$is_revision ? '1' : '0',
	$token,
	$locale
);

// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
wp_redirect( $preview_url );
die();
