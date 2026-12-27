<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

/** Strumenti per leggere e semplificare l'HTML di un altro sito. */
class Html {

	/** Ciò che resta nel testo, con i soli attributi indicati. */
	private const TIENI = array(
		'p'          => array(),
		'br'         => array(),
		'hr'         => array(),
		'h2'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'ul'         => array(),
		'ol'         => array( 'start' ),
		'li'         => array(),
		'strong'     => array(),
		'em'         => array(),
		'b'          => array(),
		'i'          => array(),
		'u'          => array(),
		's'          => array(),
		'sub'        => array(),
		'sup'        => array(),
		'blockquote' => array(),
		'table'      => array(),
		'caption'    => array(),
		'thead'      => array(),
		'tbody'      => array(),
		'tfoot'      => array(),
		'tr'         => array(),
		'th'         => array( 'scope', 'colspan', 'rowspan' ),
		'td'         => array( 'colspan', 'rowspan' ),
		'a'          => array( 'href' ),
		'img'        => array( 'src', 'alt', 'class' ),
	);

	private const BLOCCHI = array( 'p', 'hr', 'h2', 'h3', 'h4', 'ul', 'ol', 'blockquote', 'table' );

	private const VIA = array( 'script', 'style', 'noscript', 'form', 'input', 'select', 'textarea', 'nav', 'svg', 'canvas', 'template', 'object', 'embed', 'link', 'meta', 'title', 'head' );

	private const RINOMINA = array(
		'h1'     => 'h2',
		'h5'     => 'h4',
		'h6'     => 'h4',
		'dt'     => 'p',
		'dd'     => 'p',
		'ins'    => 'u',
		'del'    => 's',
		'strike' => 's',
	);

	public static function documento( string $html ): DOMXPath {
		$doc    = new DOMDocument();
		$errori = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . ( '' === trim( $html ) ? '<p></p>' : str_replace( "\0", '', $html ) ), LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $errori );
		return new DOMXPath( $doc );
	}

	/** Condizione XPath per una classe CSS. */
	public static function classe( string $nome ): string {
		return "contains(concat(' ',normalize-space(@class),' '),' $nome ')";
	}

	public static function primo( DOMXPath $x, string $dove, ?DOMNode $in = null ): ?DOMElement {
		$n = $x->query( $dove, $in );
		$e = $n ? $n->item( 0 ) : null;
		return $e instanceof DOMElement ? $e : null;
	}

	/** @return list<DOMElement> copia dell'elenco, che resta valida anche se si modifica il documento */
	public static function tutti( DOMXPath $x, string $dove, ?DOMNode $in = null ): array {
		$n = $x->query( $dove, $in );
		return $n ? iterator_to_array( $n, false ) : array();
	}

	/** L'HTML contenuto in un elemento. */
	public static function dentro( DOMElement $e ): string {
		$s = '';
		foreach ( $e->childNodes as $n ) {
			$s .= $e->ownerDocument->saveHTML( $n );
		}
		return $s;
	}

	/** Molti siti dichiarano UTF-8 ma contengono anche lettere in Windows-1252: si convertono solo quelle. */
	public static function utf8( string $s ): string {
		$s = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $s );
		if ( mb_check_encoding( $s, 'UTF-8' ) ) {
			return $s;
		}
		return (string) preg_replace_callback(
			'/((?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})++)|(.)/s',
			fn( $m ) => isset( $m[2] ) ? mb_convert_encoding( $m[2], 'UTF-8', 'Windows-1252' ) : $m[1],
			$s
		);
	}

	/** Testo leggibile, senza segni e su una riga. */
	public static function piano( ?string $html ): string {
		$s = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', (string) $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[\s\x{A0}]+/u', ' ', $s ) );
	}

	/** Il testo di un elemento, su una riga. A differenza di piano() le parentesi angolari qui sono testo. */
	public static function testo( ?DOMNode $e ): string {
		return $e ? trim( (string) preg_replace( '/[\s\x{A0}]+/u', ' ', $e->textContent ) ) : '';
	}

	/** Indirizzo completo, oppure null se non è una pagina o un file del web. */
	public static function assoluto( string $url, string $pagina ): ?string {
		// In questi siti alcuni indirizzi finiscono con uno spazio, che rileggendo l'HTML diventa %20.
		$url = (string) preg_replace( '/^\s+|(?:\s|%20)+$/', '', $url );
		if ( '' === $url || '#' === $url[0] || preg_match( '#^(?!https?:)[a-z][a-z0-9+.-]*:#i', $url ) ) {
			return null;
		}
		$url = \WP_Http::make_absolute_url( str_replace( ' ', '%20', $url ), $pagina );
		return preg_match( '#^https?://[^/\s]+#i', $url ) && is_array( wp_parse_url( $url ) ) ? $url : null;
	}

	/** I due indirizzi sono dello stesso sito, con o senza "www". */
	public static function stesso_sito( string $a, string $b ): bool {
		$h = fn( $u ) => preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		return '' !== $h( $a ) && $h( $a ) === $h( $b );
	}

	/**
	 * Riduce l'HTML agli elementi semplici che WordPress sa modificare. Gli indirizzi diventano completi ma restano
	 * quelli del vecchio sito: si sostituiscono dopo aver copiato i file.
	 */
	public static function semplifica( string $html, string $pagina ): string {
		$x     = self::documento( "<!DOCTYPE html><html><body>$html</body></html>" );
		$doc   = $x->document;
		$corpo = self::primo( $x, '//body' );
		if ( ! $corpo ) {
			return '';
		}
		foreach ( self::tutti( $x, './/comment()', $corpo ) as $e ) {
			$e->parentNode->removeChild( $e );
		}
		// I video e le mappe di altri siti diventano un collegamento: così non caricano cookie di terzi.
		foreach ( self::tutti( $x, './/iframe|.//video|.//audio', $corpo ) as $e ) {
			$fonte = self::primo( $x, './/source', $e );
			$src   = self::assoluto( $e->getAttribute( 'src' ) ?: ( $fonte ? $fonte->getAttribute( 'src' ) : '' ) ?: $e->getAttribute( 'data-src' ), $pagina );
			if ( $src ) {
				$a = $doc->createElement( 'a' );
				$a->setAttribute( 'href', self::video( $src ) );
				$a->appendChild( $doc->createTextNode( trim( $e->getAttribute( 'title' ) ) ?: ( preg_match( '#youtu|vimeo#i', $src ) ? 'Guarda il video' : 'Apri il contenuto multimediale' ) ) );
				$p = $doc->createElement( 'p' );
				$p->appendChild( $a );
				$e->parentNode->replaceChild( $p, $e );
			} else {
				$e->parentNode->removeChild( $e );
			}
		}
		foreach ( self::VIA as $nome ) {
			foreach ( self::tutti( $x, ".//$nome", $corpo ) as $e ) {
				$e->parentNode->removeChild( $e );
			}
		}
		foreach ( self::tutti( $x, './/img', $corpo ) as $e ) {
			$src = self::assoluto( $e->getAttribute( 'data-src' ) ?: $e->getAttribute( 'data-lazy-src' ) ?: $e->getAttribute( 'src' ), $pagina );
			if ( ! $src || str_contains( $src, '/pvw2/img/' ) ) {
				$e->parentNode->removeChild( $e );
				continue;
			}
			$e->setAttribute( 'src', $src );
			$e->setAttribute( 'alt', trim( $e->getAttribute( 'alt' ) ) );
			$e->removeAttribute( 'class' );
		}
		foreach ( self::tutti( $x, './/a', $corpo ) as $e ) {
			$href = trim( $e->getAttribute( 'href' ) );
			$url  = preg_match( '/^(mailto|tel):/i', $href ) ? $href : self::assoluto( $href, $pagina );
			if ( $url && ( '' !== self::testo( $e ) || self::primo( $x, './/img', $e ) ) ) {
				$e->setAttribute( 'href', $url );
			} else {
				self::togli_segno( $e );
			}
		}
		foreach ( self::RINOMINA as $da => $a ) {
			foreach ( self::tutti( $x, ".//$da", $corpo ) as $e ) {
				self::rinomina( $e, $a );
			}
		}
		// Dal più interno: il testo scritto direttamente in un contenitore diventa un paragrafo.
		$blocchi = implode( '|', array_map( fn( $b ) => ".//$b", array_merge( self::BLOCCHI, array( 'div' ) ) ) );
		foreach ( array_reverse( self::tutti( $x, './/*', $corpo ) ) as $e ) {
			$nome = strtolower( $e->nodeName );
			if ( isset( self::TIENI[ $nome ] ) ) {
				foreach ( iterator_to_array( $e->attributes ) as $attr ) {
					if ( ! in_array( $attr->nodeName, self::TIENI[ $nome ], true ) ) {
						$e->removeAttributeNode( $attr );
					}
				}
				continue;
			}
			$paragrafo = in_array( $nome, array( 'div', 'figcaption', 'address', 'summary', 'pre', 'section', 'article' ), true )
				&& '' !== self::testo( $e ) && ! self::primo( $x, $blocchi, $e )
				&& ! self::primo( $x, 'ancestor::p|ancestor::li|ancestor::td|ancestor::th|ancestor::a|ancestor::h2|ancestor::h3|ancestor::h4', $e );
			$paragrafo ? self::rinomina( $e, 'p' ) : self::togli_segno( $e );
		}
		self::raccogli( $corpo );
		self::togli_vuoti( $x, $corpo );

		$pezzi = array();
		foreach ( self::tutti( $x, './/text()', $corpo ) as $t ) {
			$t->nodeValue = (string) preg_replace( '/[\s\x{A0}]+/u', ' ', $t->nodeValue );
		}
		foreach ( $corpo->childNodes as $n ) {
			$pezzi[] = trim( $doc->saveHTML( $n ) );
		}
		return implode( "\n\n", array_filter( $pezzi, 'strlen' ) );
	}

	/** Il testo e gli elementi in riga rimasti fuori da ogni blocco finiscono in un paragrafo. */
	private static function raccogli( DOMElement $corpo ): void {
		$p = null;
		foreach ( iterator_to_array( $corpo->childNodes ) as $n ) {
			if ( $n instanceof DOMElement && in_array( strtolower( $n->nodeName ), self::BLOCCHI, true ) ) {
				$p = null;
				continue;
			}
			if ( ! $p ) {
				$p = $corpo->ownerDocument->createElement( 'p' );
				$corpo->insertBefore( $p, $n );
			}
			$p->appendChild( $n );
		}
	}

	private static function togli_vuoti( DOMXPath $x, DOMElement $corpo ): void {
		do {
			$tolti = 0;
			foreach ( self::tutti( $x, './/p|.//h2|.//h3|.//h4|.//li|.//ul|.//ol|.//strong|.//em|.//b|.//i|.//u|.//s|.//a|.//blockquote', $corpo ) as $e ) {
				if ( $e->parentNode && '' === self::testo( $e ) && ! self::primo( $x, './/img|.//hr|.//table', $e ) ) {
					// Uno spazio in grassetto resta uno spazio.
					$e->parentNode->replaceChild( $corpo->ownerDocument->createTextNode( ' ' ), $e );
					++$tolti;
				}
			}
		} while ( $tolti );
	}

	private static function togli_segno( DOMElement $e ): void {
		while ( $e->firstChild ) {
			$e->parentNode->insertBefore( $e->firstChild, $e );
		}
		$e->parentNode->removeChild( $e );
	}

	private static function rinomina( DOMElement $e, string $nome ): void {
		$n = $e->ownerDocument->createElement( $nome );
		while ( $e->firstChild ) {
			$n->appendChild( $e->firstChild );
		}
		$e->parentNode->replaceChild( $n, $e );
	}

	/** L'indirizzo della pagina del video al posto di quello del riquadro. */
	private static function video( string $src ): string {
		if ( preg_match( '#youtube(?:-nocookie)?\.com/embed/([\w-]{6,})#i', $src, $m ) ) {
			return 'https://www.youtube.com/watch?v=' . $m[1];
		}
		return preg_match( '#player\.vimeo\.com/video/(\d+)#i', $src, $m ) ? 'https://vimeo.com/' . $m[1] : $src;
	}

	/**
	 * Cambia gli indirizzi di immagini e collegamenti in un testo già semplificato.
	 *
	 * @param callable(DOMElement): ?bool $immagine     Riceve l'elemento; con false l'immagine si toglie.
	 * @param callable(string): ?string   $collegamento Riceve l'indirizzo; con null resta com'è.
	 */
	public static function cambia( string $html, ?callable $immagine, ?callable $collegamento ): string {
		$html = (string) preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) use ( $immagine ) {
				if ( ! $immagine ) {
					return $m[0];
				}
				$e = self::primo( self::documento( $m[0] ), '//img' );
				return $e && false !== $immagine( $e ) ? $e->ownerDocument->saveHTML( $e ) : '';
			},
			$html
		);
		if ( $collegamento ) {
			$html = (string) preg_replace_callback(
				'/(<a\b[^>]*\bhref=")([^"]+)(")/i',
				function ( $m ) use ( $collegamento ) {
					$nuovo = $collegamento( html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					return null === $nuovo ? $m[0] : $m[1] . esc_url( $nuovo ) . $m[3];
				},
				$html
			);
		}
		return $html;
	}
}
