<?php
/**
 * Plain-text extraction and word counting for rule checks.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Pure string analysis: no WordPress filters, no shortcode execution, no
 * block rendering, no database access.
 *
 * Plain text is what a reader would see from the saved markup, approximated
 * by: removing HTML comments (including block delimiters), removing script,
 * style and template elements with their content, replacing every tag with a
 * space, optionally removing shortcode tags (keeping enclosed text), then
 * decoding HTML entities.
 *
 * Every method returns null (or false) when the input is not valid UTF-8 or a
 * regular expression fails (for example on pathological input), so callers
 * can report "not evaluated" instead of guessing.
 */
final class Text {

	/**
	 * Elements that are content without containing text.
	 */
	public const MEDIA_TAGS = array( 'img', 'video', 'audio', 'iframe', 'embed', 'object', 'svg', 'picture', 'canvas' );

	/**
	 * Plain text of a markup string.
	 *
	 * @param string $markup           Saved HTML/block markup.
	 * @param bool   $strip_shortcodes Remove shortcode tags such as [gallery] or [/caption] (enclosed text is kept).
	 */
	public static function plain( string $markup, bool $strip_shortcodes = false ): ?string {
		if ( ! self::is_utf8( $markup ) ) {
			return null;
		}

		// Comments and script/style/template elements are removed by a linear
		// scan: lazy regular expressions hit PCRE's backtrack limit on large
		// blocks, which would make content rules unevaluable.
		$text = preg_replace( '#</?[a-zA-Z][^>]*>#', ' ', self::strip_hidden( $markup ) );

		if ( null !== $text && $strip_shortcodes ) {
			$text = preg_replace( '#\[\[?/?[a-zA-Z][\w-]*(?:[\s/][^\[\]]*)?\]\]?#u', ' ', $text );
		}

		if ( null === $text ) {
			return null;
		}

		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Remove HTML comments and script, style and template elements (with
	 * their contents) in one pass. An unclosed comment or element runs to the
	 * end of the markup, as in a browser. Each removed part becomes a space.
	 *
	 * @param string $markup Markup.
	 */
	private static function strip_hidden( string $markup ): string {
		$out    = '';
		$copy   = 0; // Start of markup not yet copied to $out.
		$search = 0;
		$length = strlen( $markup );

		for ( $open = strpos( $markup, '<' ); false !== $open; $open = strpos( $markup, '<', $search ) ) {
			$end = null;
			if ( 0 === substr_compare( $markup, '<!--', $open, 4 ) ) {
				$close = strpos( $markup, '-->', $open + 4 );
				$end   = false === $close ? $length : $close + 3;
			} else {
				foreach ( array( 'script', 'style', 'template' ) as $tag ) {
					$name_end = $open + 1 + strlen( $tag );
					if ( $name_end > $length || 0 !== substr_compare( $markup, $tag, $open + 1, strlen( $tag ), true )
						|| ( $name_end < $length && ( ctype_alnum( $markup[ $name_end ] ) || '_' === $markup[ $name_end ] ) ) ) {
						continue;
					}
					$end = self::element_end( $markup, $tag, $name_end );
					break;
				}
			}

			if ( null === $end ) {
				$search = $open + 1;
				continue;
			}

			$out   .= substr( $markup, $copy, $open - $copy ) . ' ';
			$copy   = $end;
			$search = $end;
		}

		return $out . substr( $markup, $copy );
	}

	/**
	 * Offset just after the closing tag of a script/style/template element
	 * whose name ends at $from, or the end of the markup when it is not closed.
	 *
	 * @param string $markup Markup.
	 * @param string $tag    Lower-case element name.
	 * @param int    $from   Offset after the element name in the opening tag.
	 */
	private static function element_end( string $markup, string $tag, int $from ): int {
		$length = strlen( $markup );
		for ( $close = stripos( $markup, '</' . $tag, $from ); false !== $close; $close = stripos( $markup, '</' . $tag, $after ) ) {
			$after = $close + 2 + strlen( $tag );
			$gt    = $after;
			while ( $gt < $length && false !== strpos( " \t\n\r\f", $markup[ $gt ] ) ) {
				++$gt;
			}
			if ( $gt < $length && '>' === $markup[ $gt ] ) {
				return $gt + 1;
			}
		}

		return $length;
	}

	/**
	 * Whether text contains a visible character: anything other than whitespace,
	 * Unicode separators (including no-break spaces) and format characters
	 * (including zero-width spaces and soft hyphens). Invalid UTF-8 is not visible.
	 *
	 * @param string $text Plain text.
	 */
	public static function has_visible_text( string $text ): bool {
		return 1 === preg_match( '/[^\s\p{Z}\p{Cf}]/u', $text );
	}

	/**
	 * Whether markup embeds media or a dynamic block, which count as content
	 * even without text: a media element (MEDIA_TAGS) or a self-closing block
	 * delimiter such as <!-- wp:latest-posts /--> or <!-- wp:block {"ref":5} /-->.
	 *
	 * @param string $markup Saved markup.
	 */
	public static function has_embedded_content( string $markup ): bool {
		if ( 1 === preg_match( '#<(?:' . implode( '|', self::MEDIA_TAGS ) . ')\b#i', $markup ) ) {
			return true;
		}

		return 1 === preg_match( '#<!--\s+wp:[a-z][a-z0-9_-]*(?:/[a-z][a-z0-9_-]*)?\s(?:[^>]*?\s)?/-->#', $markup );
	}

	/**
	 * Whether markup has content: visible text (shortcodes count) or embedded
	 * content. Null when the markup cannot be analysed.
	 *
	 * @param string $markup Saved markup.
	 */
	public static function has_content( string $markup ): ?bool {
		$text = self::plain( $markup );
		if ( null === $text ) {
			return null;
		}

		return self::has_visible_text( $text ) || self::has_embedded_content( $markup );
	}

	/**
	 * Number of words in markup.
	 *
	 * A word is a run of letters, combining marks and digits, optionally joined
	 * by an apostrophe, hyphen, period or underscore ("don't", "e-mail", "3.14").
	 * Each Han ideograph, Hiragana and Katakana character counts as one word,
	 * because those scripts do not separate words with spaces. Scripts without
	 * spaces that are not ideographic (Thai, Lao, Khmer, Myanmar) count one word
	 * per unbroken run, so they are undercounted. Punctuation, symbols and emoji
	 * are not words. Every tag separates words ("super<b>man</b>" is two words),
	 * as in the WordPress editor's own word counter, so the number an editor sees
	 * there is close to this one. Shortcode tags are removed; text inside enclosing shortcodes
	 * counts; output generated by shortcodes or dynamic blocks does not.
	 *
	 * @param string $markup Saved markup.
	 */
	public static function count_words( string $markup ): ?int {
		$text = self::plain( $markup, true );
		if ( null === $text ) {
			return null;
		}

		$cjk   = '\p{Han}\p{Hiragana}\p{Katakana}';
		$char  = "(?:(?![{$cjk}])[\\p{L}\\p{M}\\p{N}])";
		$count = preg_match_all( "/[{$cjk}]|{$char}+(?:['’\\-._]{$char}+)*/u", $text );

		return false === $count ? null : $count;
	}

	/**
	 * Whether a string is valid UTF-8.
	 *
	 * @param string $text Text.
	 */
	public static function is_utf8( string $text ): bool {
		return 1 === preg_match( '//u', $text );
	}
}
