<?php
/**
 * Tests for plain-text extraction and word counting.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\Text;

/**
 * @covers \PublishGuard\Domain\Text
 */
final class TextTest extends TestCase {

	/**
	 * Markup that a reader would see as empty.
	 *
	 * @dataProvider provide_empty_markup
	 */
	public function test_empty_markup_has_no_content( string $markup ): void {
		$this->assertFalse( Text::has_content( $markup ) );
		$this->assertSame( 0, Text::count_words( $markup ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_empty_markup(): array {
		return array(
			'empty string'            => array( '' ),
			'spaces and newlines'     => array( " \n\t\r\n " ),
			'empty paragraph'         => array( '<p></p>' ),
			'nbsp paragraph'          => array( '<p>&nbsp;</p>' ),
			'nbsp character'          => array( "<p>\u{00A0}</p>" ),
			'numeric nbsp entity'     => array( '<p>&#160;&#xA0;</p>' ),
			'line breaks'             => array( '<p><br></p><br/><br />' ),
			'empty paragraph block'   => array( "<!-- wp:paragraph -->\n<p></p>\n<!-- /wp:paragraph -->" ),
			'empty heading and group' => array( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading"></h2><!-- /wp:heading --></div><!-- /wp:group -->' ),
			'spacer and separator'    => array( '<!-- wp:spacer --><div style="height:100px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer --><!-- wp:separator --><hr class="wp-block-separator"/><!-- /wp:separator -->' ),
			'html comment only'       => array( '<!-- draft notes: add intro -->' ),
			'unclosed comment'        => array( '<!-- forgot to close <p>Hidden</p>' ),
			'script and style only'   => array( '<script>document.write("Hello")</script><style>p{color:red}</style>' ),
			'zero-width characters'   => array( "<p>\u{200B}\u{200C}\u{FEFF}\u{00AD}</p>" ),
			'ideographic space'       => array( "<p>\u{3000}</p>" ),
			'empty list'              => array( '<ul><li></li><li> </li></ul>' ),
		);
	}

	/**
	 * Markup with content but no text.
	 *
	 * @dataProvider provide_embedded_content
	 */
	public function test_embedded_content_counts_as_content_without_words( string $markup ): void {
		$this->assertTrue( Text::has_content( $markup ) );
		$this->assertSame( 0, Text::count_words( $markup ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_embedded_content(): array {
		return array(
			'image block'      => array( '<!-- wp:image {"id":5} --><figure class="wp-block-image"><img src="a.jpg" alt=""/></figure><!-- /wp:image -->' ),
			'video'            => array( '<video controls src="a.mp4"></video>' ),
			'iframe'           => array( '<IFRAME src="https://example.com"></IFRAME>' ),
			'dynamic block'    => array( '<!-- wp:latest-posts /-->' ),
			'namespaced block' => array( '<!-- wp:acme/pricing-table {"plan":"pro"} /-->' ),
			'reusable block'   => array( '<!-- wp:block {"ref":12} /-->' ),
		);
	}

	public function test_text_after_markup_is_visible(): void {
		$this->assertTrue( Text::has_content( '<p>x</p>' ) );
		$this->assertTrue( Text::has_content( '&lt;p&gt;' ), 'Escaped markup is visible text.' );
		$this->assertTrue( Text::has_content( '[contact-form id="1"]' ), 'A shortcode is content for R06.' );
		$this->assertTrue( Text::has_content( 'a < b' ), 'A lone < is text, not a tag.' );
		$this->assertFalse( Text::has_content( '<p class="lead"></p>' ) );
	}

	/**
	 * @dataProvider provide_word_counts
	 */
	public function test_word_counts( string $markup, int $expected ): void {
		$this->assertSame( $expected, Text::count_words( $markup ) );
	}

	/**
	 * @return array<string, array{string, int}>
	 */
	public static function provide_word_counts(): array {
		return array(
			'plain'                    => array( 'The quick brown fox', 4 ),
			'tags separate words'      => array( '<p>one</p><p>two</p><li>three</li>', 3 ),
			'tags split like core'     => array( 'super<b>man</b>', 2 ),
			'blocks and comments'      => array( "<!-- wp:paragraph -->\n<p>Hello world</p>\n<!-- /wp:paragraph -->", 2 ),
			'contractions and hyphens' => array( "Don't re-use e-mail’s", 3 ),
			'numbers and decimals'     => array( 'Version 3.14 released in 2026', 5 ),
			'punctuation not words'    => array( 'Hello — world… ! ? -- ...', 2 ),
			'emoji not words'          => array( 'Launch 🚀 day 🎉', 2 ),
			'entities decoded'         => array( 'caf&eacute; na&iuml;ve &amp; co', 3 ),
			'accented latin'           => array( 'Ça été très éprouvant', 4 ),
			'german'                   => array( 'Größenänderung der Straße', 3 ),
			'greek'                    => array( 'Γειά σου κόσμε', 3 ),
			'cyrillic'                 => array( 'Привет, мир!', 2 ),
			'arabic'                   => array( 'مرحبا بالعالم', 2 ),
			'hebrew'                   => array( 'שלום עולם', 2 ),
			'devanagari with marks'    => array( 'नमस्ते दुनिया', 2 ),
			'korean uses spaces'       => array( '안녕하세요 세계', 2 ),
			'chinese per character'    => array( '你好世界', 4 ),
			'japanese mixed'           => array( 'こんにちは世界 and English', 9 ),
			'thai undercounted'        => array( 'สวัสดีชาวโลก', 1 ),
			'decomposed accents'       => array( "cafe\u{0301} ole\u{0301}", 2 ),
			'shortcodes removed'       => array( '[gallery ids="1,2,3"] Two words [/gallery]', 2 ),
			'enclosed text kept'       => array( '[caption id="a"]<img src="x.jpg"> A red bike[/caption]', 3 ),
			'self-closing shortcode'   => array( 'Before [audio src="a.mp3" /] after', 2 ),
			'citation number counts'   => array( 'As noted [1] earlier', 4 ),
			'script content ignored'   => array( 'Visible <script>var hidden = "a b c";</script> text', 2 ),
			'nbsp separates words'     => array( 'one&nbsp;two', 2 ),
			'alt text not counted'     => array( '<img alt="many words here"> Caption', 1 ),
		);
	}

	public function test_invalid_utf8_is_not_analysed(): void {
		$this->assertNull( Text::plain( "abc\xC3\x28" ) );
		$this->assertNull( Text::count_words( "abc\xC3\x28" ) );
		$this->assertNull( Text::has_content( "\xFF" ) );
		$this->assertFalse( Text::is_utf8( "\xC3\x28" ) );
		$this->assertTrue( Text::is_utf8( 'ok ✓' ) );
	}

	public function test_large_content_is_handled(): void {
		$markup = str_repeat( "<!-- wp:paragraph -->\n<p>Lorem ipsum dolor sit amet.</p>\n<!-- /wp:paragraph -->\n", 20000 );

		$this->assertSame( 100000, Text::count_words( $markup ) );
	}

	public function test_plain_text_keeps_shortcodes_unless_asked(): void {
		$this->assertSame( '[b]x[/b]', trim( (string) Text::plain( '<p>[b]x[/b]</p>' ) ) );
		$this->assertSame( 'x', trim( (string) Text::plain( '<p>[b]x[/b]</p>', true ) ) );
	}

	/**
	 * Large comments and script/style/template blocks are removed in linear
	 * time; a regex backtrack failure used to make content rules unevaluable.
	 */
	public function test_large_hidden_blocks_are_removed_not_unevaluable(): void {
		$big = str_repeat( 'x', 1000000 );
		foreach ( array(
			'<!--' . $big . '--><p>hi</p>',
			'<p>hi</p><!--' . $big,
			'<script>' . $big . '</script><p>hi</p>',
			'<p>hi</p><style media="all">' . $big,
			'<TEMPLATE>' . $big . '</template ><p>hi</p>',
		) as $markup ) {
			$this->assertTrue( Text::has_content( $markup ) );
			$this->assertSame( 1, Text::count_words( $markup ) );
		}
		$this->assertFalse( Text::has_content( '<!--' . $big . '-->' ) );
		$this->assertSame( 0, Text::count_words( '<script>' . $big . '</script>' ) );
	}

	public function test_hidden_elements_are_matched_exactly(): void {
		$this->assertSame( 'one three', Text::plain( 'one<SCRIPT type="x">two</SCRIPT	>three' ) );
		$this->assertSame( 3, Text::count_words( '<p>one</p><SCRIPT type="x">two</SCRIPT ><p>three</p><scripts>four</scripts>' ) );
		$this->assertSame( 2, Text::count_words( '<p>a</p><script>x</scripted> still script</script><p>b</p>' ) );
		$this->assertSame( 2, Text::count_words( 'a <!-- c -- > still comment --> b' ) );
		$this->assertSame( 1, Text::count_words( 'a <script' ) );
		$this->assertSame( 2, Text::count_words( 'a <stylesheet> b' ) );
	}
}
