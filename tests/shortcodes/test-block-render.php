<?php
/**
 * A block is rendered by calling its handler, never as shortcode text, and what a
 * block prints cannot run as a shortcode afterwards.
 */

use AyeCode\SuperDuper\Utils;

$sd_sc_runs = 0;
$sd_sc_seen = array();

// Stands in for a block's handler: records what it was given.
add_shortcode(
	'sd_sc_block',
	static function ( $atts, $content = '' ) use ( &$sd_sc_seen ) {
		$sd_sc_seen = array(
			'atts'     => $atts,
			'content'  => $content,
			'is_block' => Utils::is_block_render(),
		);

		return '<div class="sd-sc-block">' . ( $atts['text'] ?? '' ) . $content . '</div>';
	}
);

// Stands in for any shortcode a visitor might type.
add_shortcode(
	'sd_sc_probe',
	static function () use ( &$sd_sc_runs ) {
		++$sd_sc_runs;

		return 'PROBE-RAN';
	}
);

$block = static function ( array $attrs, string $inner = '' ) {
	return sd_blocks_render_blocks(
		$inner,
		array(
			'blockName' => 'sd/sc-block',
			'attrs'     => $attrs,
		)
	);
};

SD_SC_Test::group( 'render/settings' );

$values = array(
	'plain'    => 'Hello',
	'brackets' => 'Prices [from] $10',
	'tags'     => 'Build <em>sites</em> & more',
	'quotes'   => 'It\'s "quoted"',
	'url'      => 'http://x.test/i.php?a=1&b=2',
	'slash'    => 'a\\b',
	'zero'     => '0',
	'empty'    => '',
	'bool'     => true,
	'list'     => array( 'a', 'b' ),
);

foreach ( $values as $name => $value ) {
	// What the handler received when the block was still written as shortcode text.
	do_shortcode( sd_build_shortcode( 'sd_sc_block', array( 'text' => $value ) ) );
	$old = $sd_sc_seen['atts']['text'] ?? null;

	$block(
		array(
			'sd_shortcode' => 'sd_sc_block',
			'text'         => $value,
		)
	);
	$new = $sd_sc_seen['atts']['text'] ?? null;

	if ( 'brackets' === $name ) {
		// The one case the shortcode text got wrong: a bracket ended the tag early.
		SD_SC_Test::same( 'a bracket in a setting arrives whole', 'Prices [from] $10', $new );
		continue;
	}

	SD_SC_Test::same( "$name: same value as the shortcode text gave", $old, $new );
}

$block(
	array(
		'sd_shortcode' => "[sd_sc_block text='stored' other='kept']",
		'text'         => 'block wins',
		'content'      => 'dropped',
		'metadata'     => array( 'name' => 'dropped' ),
	)
);
SD_SC_Test::same( 'a stored shortcode string gives its tag and defaults', array( 'text' => 'block wins', 'other' => 'kept' ), $sd_sc_seen['atts'] );
SD_SC_Test::same( 'the handler knows it renders a block', true, $sd_sc_seen['is_block'] );

do_shortcode( '[sd_sc_block text="typed"]' );
SD_SC_Test::same( 'a typed shortcode is not a block render', false, $sd_sc_seen['is_block'] );
SD_SC_Test::same( 'no block render is left open', false, Utils::is_block_render() );

SD_SC_Test::same(
	'an unregistered tag prints nothing but the debug note',
	sd_missing_shortcode_notice( 'sd_sc_missing' ),
	$block( array( 'sd_shortcode' => 'sd_sc_missing' ) )
);

SD_SC_Test::group( 'render/no shortcode runs' );

$sd_sc_runs = 0;
$html       = $block(
	array(
		'sd_shortcode'       => 'sd_sc_block',
		'sd_shortcode_close' => 'sd_sc_block',
	),
	'<p>A comment: [sd_sc_probe]</p>'
);
SD_SC_Test::same( 'what a nested block wraps is not scanned', 0, $sd_sc_runs );
SD_SC_Test::same( 'what a nested block wraps is printed as it was', '<div class="sd-sc-block"><p>A comment: [sd_sc_probe]</p></div>', $html );

$sd_sc_runs = 0;
$html       = $block(
	array(
		'sd_shortcode' => 'sd_sc_block',
		'text'         => 'Hi [sd_sc_probe]',
	)
);
SD_SC_Test::same( 'a shortcode in a setting does not run', 0, $sd_sc_runs );

do_shortcode( do_shortcode( $html ) );
SD_SC_Test::same( 'nor when the post content is scanned afterwards, twice', 0, $sd_sc_runs );

SD_SC_Test::group( 'neutralize' );

SD_SC_Test::same( 'brackets become entities', 'a &#91;b&#93; c', Utils::neutralize_shortcodes( 'a [b] c' ) );
SD_SC_Test::same( 'block delimiters are removed', 'a c', Utils::neutralize_shortcodes( 'a <!-- wp:x {"a":1} /-->c' ) );
SD_SC_Test::same( 'a non-string is returned as it is', 5, Utils::neutralize_shortcodes( 5 ) );
SD_SC_Test::same( 'the global function is the same', 'a &#91;b&#93;', sd_neutralize_shortcodes( 'a [b]' ) );

SD_SC_Test::same(
	'block output: only a bracket that opens a registered shortcode',
	'<div data-x=\'[1,2]\' data-y=\'["gallery"]\'>&#91;sd_sc_probe] &#91;/sd_sc_block] [nope] [sd_sc_probe-x]</div>',
	Utils::neutralize_block_output( '<div data-x=\'[1,2]\' data-y=\'["gallery"]\'>[sd_sc_probe] [/sd_sc_block] [nope] [sd_sc_probe-x]</div>' )
);
SD_SC_Test::same(
	'block output: a script and a style are left alone',
	'<script>var a=[sd_sc_probe];</script>&#91;sd_sc_probe]<style>a[sd_sc_probe]{}</style>',
	Utils::neutralize_block_output( '<script>var a=[sd_sc_probe];</script>[sd_sc_probe]<style>a[sd_sc_probe]{}</style>' )
);

remove_shortcode( 'sd_sc_block' );
remove_shortcode( 'sd_sc_probe' );
