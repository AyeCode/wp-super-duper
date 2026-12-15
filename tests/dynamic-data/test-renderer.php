<?php
/**
 * Renderer against a throwaway post.
 */

use AyeCode\SuperDuper\DynamicData\Context;
use AyeCode\SuperDuper\DynamicData\Registry;
use AyeCode\SuperDuper\DynamicData\Renderer;

$post_id = wp_insert_post(
	array(
		'post_title'   => 'Fish & Chips',
		'post_content' => 'Content with {post_content} inside it.',
		'post_excerpt' => 'one two three four five six',
		'post_status'  => 'publish',
		'post_date'    => '2026-03-04 13:05:00',
	)
);
update_post_meta( $post_id, 'price', '12.50' );
update_post_meta( $post_id, '_secret', 'hidden' );
update_post_meta( $post_id, 'list', array( 'a', 'b' ) );

$ctx    = new Context( $post_id );
$render = static fn( string $text ) => Renderer::render( $text, $ctx );
$link   = esc_url( get_permalink( $post_id ) );

SD_DD_Test::group( 'render/basics' );

SD_DD_Test::same( 'title is escaped', 'Fish &amp; Chips', $render( '{post_title}' ) );
SD_DD_Test::same( 'surrounding text kept', 'Hi Fish &amp; Chips!', $render( 'Hi {post_title}!' ) );
SD_DD_Test::same( 'number', (string) $post_id, $render( '{post_id}' ) );
SD_DD_Test::same( 'link', '<a href="' . $link . '">Fish &amp; Chips</a>', $render( '{post_title @link}' ) );
SD_DD_Test::same( 'link new tab', '<a href="' . $link . '" target="_blank" rel="noopener noreferrer">Fish &amp; Chips</a>', $render( '{post_title @link @new_tab}' ) );
SD_DD_Test::same( 'words', 'one two three&hellip;', $render( '{post_excerpt @words:3}' ) );

SD_DD_Test::group( 'render/dates' );

SD_DD_Test::same( 'post date letter', '2026', $render( '{post_date:Y}' ) );
SD_DD_Test::same( 'post date with colon', '13:05', $render( '{post_date:H:i}' ) );
SD_DD_Test::same( 'post date with comma', 'March 4, 2026', $render( '{post_date:F j, Y}' ) );
SD_DD_Test::same( 'post date slashes', '04/03/2026', $render( '{post_date:d/m/Y}' ) );
SD_DD_Test::same( 'named format', '1:05 PM', $render( "{post_date @format:'g:i A'}" ) );
SD_DD_Test::same( 'named beats shorthand', '2026', $render( "{post_date:H:i @format:Y}" ) );
SD_DD_Test::same( 'current year', wp_date( 'Y' ), $render( '{current_date:Y}' ) );
SD_DD_Test::same( 'site default', wp_date( get_option( 'date_format' ) ), $render( '{current_date}' ) );

SD_DD_Test::group( 'render/meta' );

SD_DD_Test::same( 'post meta', '12.50', $render( '{post_meta:price}' ) );
SD_DD_Test::same( 'protected meta blocked', 'n/a', $render( "{post_meta:_secret @fallback:'n/a'}" ) );
SD_DD_Test::same( 'array meta empty', '', $render( '{post_meta:list}' ) );
SD_DD_Test::same( 'missing required key renders fallback', 'x', $render( "{post_meta @fallback:x}" ) );

add_filter( 'sd_dynamic_data_meta_key_allowed', $allow = static fn( $ok, $key ) => '_secret' === $key ? true : $ok, 10, 2 );
SD_DD_Test::same( 'protected meta opted in', 'hidden', $render( '{post_meta:_secret}' ) );
remove_filter( 'sd_dynamic_data_meta_key_allowed', $allow, 10 );

SD_DD_Test::group( 'render/fallback' );

SD_DD_Test::same( 'missing meta fallback', 'POA', $render( "{post_meta:nope @fallback:'POA'}" ) );
SD_DD_Test::same( 'fallback escaped', '&lt;b&gt;', $render( "{post_meta:nope @fallback:'<b>'}" ) );
SD_DD_Test::same( 'empty without fallback', '[]', $render( '[{post_meta:nope}]' ) );

SD_DD_Test::group( 'render/untouched' );

SD_DD_Test::same( 'unknown tag', '{nope_tag}', $render( '{nope_tag}' ) );
SD_DD_Test::same( 'css', '.a{color:red}', $render( '.a{color:red}' ) );
SD_DD_Test::same( 'primary on tag without one', '{post_id:postId}', $render( '{post_id:postId}' ) );
SD_DD_Test::same( 'json', '{"a":1}', $render( '{"a":1}' ) );
SD_DD_Test::same( 'unknown args ignored', 'Fish &amp; Chips', $render( '{post_title @future:1}' ) );

add_filter( 'sd_dynamic_data_unknown_tag', '__return_empty_string' );
SD_DD_Test::same( 'unknown tag removed by filter', '[]', $render( '[{nope_tag}]' ) );
remove_filter( 'sd_dynamic_data_unknown_tag', '__return_empty_string' );

SD_DD_Test::group( 'render/content' );

$content = $render( '{post_content}' );
SD_DD_Test::same( 'content does not recurse', true, false !== strpos( $content, 'Content with' ) && substr_count( $content, 'Content with' ) === 1 );

SD_DD_Test::group( 'registry' );

add_action(
	'sd_dynamic_data_register',
	static function () {
		Registry::register(
			'test_shout',
			array(
				'label'    => 'Shout',
				'args'     => array(
					array(
						'key'     => 'times',
						'type'    => 'number',
						'default' => 1,
						'primary' => true,
					),
				),
				'callback' => static fn( array $args ) => str_repeat( 'hey', (int) $args['times'] ),
			)
		);
	}
);
// The action only fires on first load, which has already happened above.
do_action( 'sd_dynamic_data_register' );
SD_DD_Test::same( 'addon tag', 'heyheyhey', $render( '{test_shout:3}' ) );
SD_DD_Test::same( 'number arg rejects text', 'hey', $render( '{test_shout:lots}' ) );

$schema = Registry::get_client_schema();
$names  = array_column( $schema['tags'], 'name' );
SD_DD_Test::same( 'schema lists core tags', true, in_array( 'post_meta', $names, true ) && in_array( 'current_date', $names, true ) );
SD_DD_Test::same( 'schema has no callbacks', false, strpos( wp_json_encode( $schema ), 'callback' ) !== false );
$date = $schema['tags'][ array_search( 'current_date', $names, true ) ];
SD_DD_Test::same( 'date presets resolved for the editor', true, is_array( $date['args'][0]['options'] ) && count( $date['args'][0]['options'] ) > 3 );
SD_DD_Test::same( 'url tags take no link modifier', array( 'fallback' ), $schema['tags'][ array_search( 'post_url', $names, true ) ]['modifiers'] );

wp_delete_post( $post_id, true );

$modifiers_of = static fn( string $name ) => $schema['tags'][ array_search( $name, $names, true ) ]['modifiers'];
SD_DD_Test::same( 'dates take no word limit', array( 'link', 'new_tab', 'fallback' ), $modifiers_of( 'post_date' ) );
SD_DD_Test::same( 'fallback is listed last', array( 'words', 'link', 'new_tab', 'fallback' ), $modifiers_of( 'post_title' ) );

SD_DD_Test::group( 'render/shortcodes' );

// A value is scanned for shortcodes after it is printed, so it must not hold one.
add_shortcode( 'sd_dd_probe', static fn() => 'RAN' );
$inert = static fn( string $html ) => false === strpos( do_shortcode( do_shortcode( html_entity_decode( $html, ENT_QUOTES ) ) ), 'RAN' );
$user  = get_current_user_id();
$probe = wp_insert_post(
	array(
		'post_title'   => 'Hi [sd_dd_probe] &#91;sd_dd_probe&#93;',
		'post_content' => '<p data-list="[1,2]">Body</p>',
		'post_status'  => 'publish',
	)
);
update_post_meta( $probe, 'note', '[sd_dd_probe]' );
$probe_ctx = new Context( $probe );

SD_DD_Test::same( 'a shortcode in a title does not run', true, $inert( Renderer::render( '{post_title}', $probe_ctx ) ) );
SD_DD_Test::same( 'a shortcode in a custom field does not run', true, $inert( Renderer::render( '{post_meta:note}', $probe_ctx ) ) );
SD_DD_Test::same( 'a shortcode in a fallback does not run', true, $inert( Renderer::render( "{post_meta:none @fallback:'[sd_dd_probe]'}", $probe_ctx ) ) );
SD_DD_Test::same( 'the brackets are still printed', true, false !== strpos( Renderer::render( '{post_title}', $probe_ctx ), '[' ) );
SD_DD_Test::same( 'brackets in markup that are not a shortcode are left alone', true, false !== strpos( Renderer::render( '{post_content}', $probe_ctx ), 'data-list="[1,2]"' ) );

$_GET['sd_dd_q'] = '[sd_dd_probe]';
SD_DD_Test::same( 'a shortcode in a request parameter does not run', true, $inert( Renderer::render( '{request_parameter:sd_dd_q}', $probe_ctx ) ) );

foreach (
	array(
		'javascript:alert(1)'            => '',
		' JaVa ScRiPt:alert(1)'          => '',
		'&#106;avascript:alert(1)'       => '',
		'javascript&colon;alert(1)'      => '',
		'&amp;#106;avascript:alert(1)'   => '',
		'data:text/html,x'               => '',
		'vbscript:x'                     => '',
		'https://example.com/a?b=1'      => 'https://example.com/a?b=1',
		'/back/here'                     => '/back/here',
		'note: call back'                => 'note: call back',
		'my javascript: notes'           => 'my javascript: notes',
	) as $sent => $want
) {
	$_GET['sd_dd_q'] = $sent;
	SD_DD_Test::same( 'request parameter: ' . $sent, $want, html_entity_decode( Renderer::render( '{request_parameter:sd_dd_q}', $probe_ctx ) ) );
}
$_GET['sd_dd_q'] = 'javascript:alert(1)';
SD_DD_Test::same( 'request parameter: a refused value shows the fallback', 'none', Renderer::render( "{request_parameter:sd_dd_q @fallback:'none'}", $probe_ctx ) );
$_COOKIE['sd_dd_c'] = 'COOKIE VALUE';
$_REQUEST['sd_dd_c'] = 'COOKIE VALUE';
SD_DD_Test::same( 'request parameter: a cookie is never read', '', Renderer::render( '{request_parameter:sd_dd_c}', $probe_ctx ) );
unset( $_GET['sd_dd_q'], $_REQUEST['sd_dd_q'], $_COOKIE['sd_dd_c'], $_REQUEST['sd_dd_c'] );
remove_shortcode( 'sd_dd_probe' );
wp_delete_post( $probe, true );

SD_DD_Test::group( 'render/access' );

// What a visitor may not read on the post's own page, a tag does not print either.
$make = static fn( string $status, string $password = '' ) => wp_insert_post(
	array(
		'post_title'    => 'Guarded',
		'post_content'  => 'SECRET BODY',
		'post_status'   => $status,
		'post_password' => $password,
		'meta_input'    => array( 'note' => 'SECRET NOTE' ),
	)
);
$tags = '{post_title}|{post_content}|{post_meta:note}';
$text = static fn( int $id ) => trim( wp_strip_all_tags( Renderer::render( $tags, new Context( $id ) ) ) );

$locked  = $make( 'publish', 'hunter2' );
$draft   = $make( 'draft' );
$private = $make( 'private' );
$open    = $make( 'publish' );

wp_set_current_user( 0 );
SD_DD_Test::same( 'password: content and custom fields are held back', false, strpos( $text( $locked ), 'SECRET' ) );
SD_DD_Test::same( 'password: the title still prints', true, false !== strpos( $text( $locked ), 'Guarded' ) );
SD_DD_Test::same( 'draft: nothing prints for a visitor', '||', $text( $draft ) );
SD_DD_Test::same( 'private: nothing prints for a visitor', '||', $text( $private ) );
SD_DD_Test::same( 'published: everything prints', true, false !== strpos( $text( $open ), 'SECRET BODY' ) && false !== strpos( $text( $open ), 'SECRET NOTE' ) );
wp_set_current_user( $user );
SD_DD_Test::same( 'draft: prints for a user who can read it', $user ? true : false, false !== strpos( $text( $draft ), 'SECRET BODY' ) );

foreach ( array( $locked, $draft, $private, $open ) as $id ) {
	wp_delete_post( $id, true );
}
