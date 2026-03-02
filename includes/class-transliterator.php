<?php
/**
 * Core transliteration engine.
 *
 * Converts UTF-8 encoded text to US-ASCII using per-codepoint lookup tables
 * stored in the plugin's data/ directory.  The algorithm is based on
 * UtfNormal::quickIsNFCVerify() from MediaWiki and uses transliteration data
 * originally derived from Sean M. Burke's Text::Unidecode CPAN module.
 */

defined( 'ABSPATH' ) || exit;

class AUST_Transliterator {

	/**
	 * In-memory cache of loaded transliteration banks.
	 * Structure: $map[ $bank ][ $langcode ][ $byte ] = 'ascii'
	 *
	 * @var array<int, array<string, array<int, string>>>
	 */
	private static array $map = [];

	/**
	 * Transliterates a UTF-8 string to ASCII.
	 *
	 * Registered as a sanitize_title filter callback (receives one argument).
	 *
	 * @param  string      $string   UTF-8 input.
	 * @param  string      $unknown  Replacement for unmappable characters (defaults to empty).
	 * @param  string|null $langcode ISO 639-1 code for language-specific variants.
	 *                               When null the site locale is used.
	 * @return string
	 */
	public static function transliterate( string $string, string $unknown = '', ?string $langcode = null ): string {

		// Pure ASCII passes through untouched — no lookup needed.
		if ( ! preg_match( '/[\x80-\xff]/', $string ) ) {
			return $string;
		}

		if ( null === $langcode ) {
			$langcode = substr( get_locale(), 0, 2 );
		}

		// Build the tail-byte length table once per request.
		static $tail_bytes;
		if ( ! isset( $tail_bytes ) ) {
			$tail_bytes = [];
			for ( $n = 0; $n < 256; $n++ ) {
				if ( $n < 0xc0 )      $remaining = 0;
				elseif ( $n < 0xe0 )  $remaining = 1;
				elseif ( $n < 0xf0 )  $remaining = 2;
				elseif ( $n < 0xf8 )  $remaining = 3;
				elseif ( $n < 0xfc )  $remaining = 4;
				elseif ( $n < 0xfe )  $remaining = 5;
				else                  $remaining = 0;
				$tail_bytes[ chr( $n ) ] = $remaining;
			}
		}

		// Split input into alternating pure-ASCII and non-ASCII runs so we can
		// fast-path large ASCII sections.
		preg_match_all(
			'/[\x00-\x7f]+|[\x80-\xff][\x00-\x40\x5b-\x5f\x7b-\xff]*/',
			$string,
			$matches
		);

		$result = '';

		foreach ( $matches[0] as $str ) {

			// ASCII run: already valid, copy verbatim.
			if ( $str[0] < "\x80" ) {
				$result .= $str;
				continue;
			}

			// Non-ASCII run: decode byte by byte.
			$head = '';
			$len  = strlen( $str ) + 1;

			for ( $i = -1; --$len; ) {
				$c = $str[ ++$i ];

				if ( $remaining = $tail_bytes[ $c ] ) {
					// Head byte of a multi-byte sequence.
					$sequence = $head = $c;

					do {
						if ( --$len && ( $c = $str[ ++$i ] ) >= "\x80" && $c < "\xc0" ) {
							$sequence .= $c;
						} else {
							if ( 0 === $len ) {
								// Premature end of string.
								$result .= $unknown;
								break 2;
							}
							// Illegal tail byte — emit replacement, reprocess current byte.
							$result .= $unknown;
							--$i;
							++$len;
							continue 2;
						}
					} while ( --$remaining );

					$n = ord( $head );

					if ( $n <= 0xdf ) {
						$ord = ( $n - 192 ) * 64
						     + ( ord( $sequence[1] ) - 128 );
					} elseif ( $n <= 0xef ) {
						$ord = ( $n - 224 ) * 4096
						     + ( ord( $sequence[1] ) - 128 ) * 64
						     + ( ord( $sequence[2] ) - 128 );
					} elseif ( $n <= 0xf7 ) {
						$ord = ( $n - 240 ) * 262144
						     + ( ord( $sequence[1] ) - 128 ) * 4096
						     + ( ord( $sequence[2] ) - 128 ) * 64
						     + ( ord( $sequence[3] ) - 128 );
					} elseif ( $n <= 0xfb ) {
						$ord = ( $n - 248 ) * 16777216
						     + ( ord( $sequence[1] ) - 128 ) * 262144
						     + ( ord( $sequence[2] ) - 128 ) * 4096
						     + ( ord( $sequence[3] ) - 128 ) * 64
						     + ( ord( $sequence[4] ) - 128 );
					} elseif ( $n <= 0xfd ) {
						$ord = ( $n - 252 ) * 1073741824
						     + ( ord( $sequence[1] ) - 128 ) * 16777216
						     + ( ord( $sequence[2] ) - 128 ) * 262144
						     + ( ord( $sequence[3] ) - 128 ) * 4096
						     + ( ord( $sequence[4] ) - 128 ) * 64
						     + ( ord( $sequence[5] ) - 128 );
					} else {
						$ord = 0;
					}

					$result .= self::lookup( $ord, $unknown, $langcode );
					$head    = '';

				} elseif ( $c < "\x80" ) {
					// Bare ASCII byte inside a non-ASCII run.
					$result .= $c;
					$head    = '';

				} elseif ( $c < "\xc0" ) {
					// Orphaned tail byte.
					if ( '' === $head ) {
						$result .= $unknown;
					}

				} else {
					// Any other unexpected byte.
					$result .= $unknown;
					$head    = '';
				}
			}
		}

		return $result;
	}

	/**
	 * Looks up the ASCII equivalent of a Unicode codepoint.
	 *
	 * @param  int    $ord      Unicode codepoint.
	 * @param  string $unknown  Fallback for unmapped codepoints.
	 * @param  string $langcode ISO 639-1 language code.
	 * @return string
	 */
	private static function lookup( int $ord, string $unknown, string $langcode ): string {
		$bank = $ord >> 8;

		if ( ! isset( self::$map[ $bank ][ $langcode ] ) ) {
			$file = AUST_DIR . 'data/' . sprintf( 'x%02x', $bank ) . '.php';

			if ( file_exists( $file ) ) {
				$aust_base    = [];
				$aust_variant = [];
				include $file; // populates $aust_base and optionally $aust_variant

				self::$map[ $bank ][ $langcode ] =
					( $langcode !== 'en' && isset( $aust_variant[ $langcode ] ) )
					? $aust_variant[ $langcode ] + $aust_base
					: $aust_base;
			} else {
				self::$map[ $bank ][ $langcode ] = [];
			}
		}

		$byte = $ord & 0xff;
		return self::$map[ $bank ][ $langcode ][ $byte ] ?? $unknown;
	}
}
