<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

/**
 * Conosce la forma dei siti realizzati con Prima Visione Web. Non hanno un'esportazione: si leggono la mappa del sito,
 * gli archivi mensili e le singole pagine. Qui non si fanno richieste e non si salva nulla: entra HTML, escono dati.
 */
class Lettore {

	/** L'archivio delle informazioni contiene le pagine del sito, quello delle news le notizie. */
	public const ARCHIVI = array(
		'archivio-news' => 'notizia',
		'archivio-info' => 'pagina',
	);

	/** Pagine che nel vecchio sito stanno fuori da ogni menu. */
	public const ALTRE = 'Altre informazioni';

	public static function riconosce( string $html ): bool {
		return (bool) preg_match( '/<meta[^>]+name="pvw-sede_codice"/i', $html ) || str_contains( $html, '/pvw2/css/' ) || str_contains( $html, '/pvw2/app/' );
	}

	/**
	 * Le regole di robots.txt che valgono per tutti.
	 *
	 * @return list<array{bool, string}> permesso o divieto, con l'inizio del percorso
	 */
	public static function robots( string $testo ): array {
		$regole = array();
		$vale   = false;
		$agenti = false;
		foreach ( preg_split( '/\R/', $testo ) as $riga ) {
			if ( ! preg_match( '/^\s*(user-agent|allow|disallow)\s*:\s*([^#\s]*)/i', $riga, $m ) ) {
				continue;
			}
			if ( 'user-agent' === strtolower( $m[1] ) ) {
				$vale   = ( $agenti && $vale ) || '*' === $m[2];
				$agenti = true;
				continue;
			}
			$agenti = false;
			if ( $vale && '' !== $m[2] ) {
				$regole[] = array( 'allow' === strtolower( $m[1] ), $m[2] );
			}
		}
		return $regole;
	}

	/** Vale la regola più lunga; a parità vince il permesso. */
	public static function ammesso( array $regole, string $percorso ): bool {
		$lunga = -1;
		$si    = true;
		foreach ( $regole as list( $permesso, $inizio ) ) {
			$modello = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $inizio, '#' ) ) . '#';
			$n       = strlen( $inizio );
			if ( preg_match( $modello, $percorso ) && ( $n > $lunga || ( $n === $lunga && $permesso ) ) ) {
				$lunga = $n;
				$si    = $permesso;
			}
		}
		return $si;
	}

	/** @return array<string, ?string> percorso => ultima modifica */
	public static function mappa( string $xml ): array {
		preg_match_all( '#<url>\s*<loc>([^<]+)</loc>(?:\s*<lastmod>([^<]*)</lastmod>)?#', $xml, $m, PREG_SET_ORDER );
		$pagine = array();
		foreach ( $m as $riga ) {
			$p = (string) wp_parse_url( html_entity_decode( trim( $riga[1] ), ENT_QUOTES | ENT_XML1, 'UTF-8' ), PHP_URL_PATH );
			if ( str_starts_with( $p, '/pagine/' ) ) {
				$pagine[ $p ] = self::data( $riga[2] ?? '' );
			}
		}
		return $pagine;
	}

	/** @return array<string, array{nome: string, url: string, ordine: int}> percorso => voce del menu che lo contiene */
	public static function menu( string $html ): array {
		$x    = Html::documento( $html );
		$menu = array();
		$n    = 0;
		foreach ( Html::tutti( $x, '//*[@data-element="menu"]/li' ) as $li ) {
			$nome = Html::testo( Html::primo( $x, './/a', $li ) );
			$tutta = Html::primo( $x, './/a[starts-with(@href,"/panoramica/")]', $li );
			foreach ( Html::tutti( $x, './/a[@href]', $li ) as $a ) {
				$p = self::percorso_pagina( $a );
				if ( $p && ! isset( $menu[ $p ] ) ) {
					$menu[ $p ] = array(
						'nome'   => $nome,
						'url'    => $tutta ? $tutta->getAttribute( 'href' ) : '',
						'ordine' => ++$n,
					);
				}
			}
		}
		return $menu;
	}

	/** @return list<string> i mesi che hanno contenuti: accanto al nome c'è quanti sono */
	public static function mesi( string $html, string $archivio ): array {
		$x    = Html::documento( $html );
		$mesi = array();
		foreach ( Html::tutti( $x, '//*[' . Html::classe( 'menu-laterale' ) . ']//a[contains(@href,"date=")]' ) as $a ) {
			$quanti = (int) Html::testo( Html::primo( $x, './/*[' . Html::classe( 'badge' ) . ']', $a ) );
			if ( $quanti > 0 && preg_match( "#/$archivio\\?date=(\\d{4}-(?:0[1-9]|1[0-2]))$#", $a->getAttribute( 'href' ), $m ) ) {
				$mesi[] = $m[1];
			}
		}
		return array_values( array_unique( $mesi ) );
	}

	/** @return array<string, array{titolo: string, copertina: string, alt: string}> percorso => ciò che dice l'elenco */
	public static function elenco( string $html ): array {
		$x    = Html::documento( $html );
		$voci = array();
		foreach ( Html::tutti( $x, '//*[@id="maincontent"]//*[' . Html::classe( 'media' ) . ']' ) as $e ) {
			$a = Html::primo( $x, './/*[' . Html::classe( 'media-body' ) . ']//a[contains(@href,"/pagine/")]', $e );
			$p = $a ? self::percorso_pagina( $a ) : null;
			if ( ! $p ) {
				continue;
			}
			$img = Html::primo( $x, './/img', $e );
			$src = $img ? trim( $img->getAttribute( 'src' ) ) : '';
			// Senza immagine il sito ne mette una generica, uguale per tutte: non si copia.
			$src        = str_contains( $src, '/pvw2/img/' ) ? '' : $src;
			$voci[ $p ] = array(
				'titolo'    => Html::testo( $a ),
				'copertina' => $src,
				'alt'       => $src ? trim( $img->getAttribute( 'alt' ) ) : '',
			);
		}
		return $voci;
	}

	/** L'elenco dice solo il mese: l'ultima modifica vale come data se cade in quel mese, altrimenti il primo giorno. */
	public static function data_notizia( string $mese, ?string $modifica ): string {
		return $modifica && str_starts_with( $modifica, $mese ) ? $modifica : "$mese-01";
	}

	/**
	 * Legge per intero una pagina.
	 *
	 * @return array{titolo: string, html: string, allegati: list<array{url: string, nome: string}>, madre: ?array{nome: string, url: string}}
	 * @throws Errore Se la pagina non ha la forma attesa.
	 */
	public static function pagina( string $html, string $url ): array {
		$x    = Html::documento( $html );
		$zona = Html::primo( $x, '//*[@id="maincontent"]//*[' . Html::classe( 'contenuto-sito' ) . ']' );
		if ( ! $zona ) {
			throw new Errore( 'La pagina non ha un testo riconoscibile.' );
		}
		$corpo    = Html::primo( $x, './/*[' . Html::classe( 'pagina' ) . ']', $zona ) ?? $zona;
		$titolo   = Html::testo( Html::primo( $x, './/h1', $zona ) );
		$madre    = self::madre( $x, $url );
		$allegati = array();
		foreach ( Html::tutti( $x, './/*[' . Html::classe( 'box-allegato-new' ) . ']', $zona ) as $e ) {
			$a    = Html::primo( $x, './/a[contains(@href,"downloadFile")]', $e ) ?? Html::primo( $x, './/a[contains(@href,"viewFile")]', $e ) ?? Html::primo( $x, './/a[@href]', $e );
			$dove = $a ? Html::assoluto( $a->getAttribute( 'href' ), $url ) : null;
			if ( $dove ) {
				$allegati[ $dove ] = array(
					'url'  => $dove,
					'nome' => Html::testo( Html::primo( $x, './/*[' . Html::classe( 'box-allegato-titolo' ) . ']', $e ) ),
				);
			}
		}
		$via = './/h1|.//h6[normalize-space(.)="Allegati"]|.//*[' . Html::classe( 'box-allegato-new' ) . ']|.//*[@data-element="topic-list"]|.//*[@data-element="metadata"]|.//*[' . Html::classe( 'menu-laterale' ) . ']';
		foreach ( Html::tutti( $x, $via, $corpo ) as $e ) {
			if ( $e->parentNode ) {
				$e->parentNode->removeChild( $e );
			}
		}
		return array(
			'titolo'   => $titolo,
			'html'     => Html::dentro( $corpo ),
			'allegati' => array_values( $allegati ),
			'madre'    => $madre,
		);
	}

	/**
	 * La pagina o la voce di menu che contiene questa: la dicono le briciole o, se manca, il menu laterale.
	 *
	 * @return ?array{nome: string, url: string}
	 */
	private static function madre( DOMXPath $x, string $url ): ?array {
		$voci = Html::tutti( $x, '//ol[' . Html::classe( 'breadcrumb' ) . ']//*[' . Html::classe( 'breadcrumb-item' ) . ']' );
		$a    = count( $voci ) > 2 ? Html::primo( $x, './/a[@href]', $voci[ count( $voci ) - 2 ] ) : null;
		if ( ! $a || str_starts_with( $a->getAttribute( 'href' ), '/archivio-' ) ) {
			$a = Html::primo( $x, '//*[' . Html::classe( 'menu-laterale' ) . ']//*[' . Html::classe( 'base-parent' ) . ']/*[' . Html::classe( 'titolo' ) . ']//a[starts-with(@href,"/pagine/")]' );
		}
		$dove = $a ? Html::assoluto( $a->getAttribute( 'href' ), $url ) : null;
		$nome = Html::testo( $a );
		if ( ! $dove || '' === $nome || wp_parse_url( $dove, PHP_URL_PATH ) === wp_parse_url( $url, PHP_URL_PATH ) ) {
			return null;
		}
		return array(
			'nome' => $nome,
			'url'  => $dove,
		);
	}

	private static function percorso_pagina( DOMElement $a ): ?string {
		$p = (string) wp_parse_url( trim( $a->getAttribute( 'href' ) ), PHP_URL_PATH );
		return str_starts_with( $p, '/pagine/' ) ? $p : null;
	}

	/** Il collegamento apre un file del vecchio sito, da copiare; i documenti di altri siti restano dove sono. */
	public static function e_file( string $url, string $sito ): bool {
		$p = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( Html::stesso_sito( $url, $sito ) && preg_match( '#/tools\.php\?(?:.*&)?act=(viewFile|downloadFile)&#', $url ) ) {
			return true;
		}
		$suo = Html::stesso_sito( $url, $sito ) || preg_match( '/(^|\.)spaggiari\.eu$/i', (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return $suo && preg_match( '/\.(' . implode( '|', Media::estensioni() ) . ')$/i', strtok( $p, '&' ) ?: '' );
	}

	/**
	 * Impronta con cui si riconosce un vecchio indirizzo. Per le pagine conta solo il percorso; "visualizza" e
	 * "scarica" dello stesso file sono la stessa cosa; per gli altri domini conta l'indirizzo intero.
	 */
	public static function chiave( string $url, string $sito ): string {
		$url = (string) preg_replace( '/#.*$/', '', $url );
		if ( ! Html::stesso_sito( $url, $sito ) ) {
			return sha1( $url );
		}
		$p        = wp_parse_url( $url );
		$percorso = mb_strtolower( rtrim( rawurldecode( $p['path'] ?? '' ), '/' ) );
		$resto    = $p['query'] ?? '';
		if ( str_ends_with( $percorso, '/tools.php' ) && preg_match( '/(?:^|&)id=(\d+)/', $resto, $m ) ) {
			return sha1( 'file:' . $m[1] );
		}
		return sha1( preg_match( '#^/(pagine|panoramica)/#', $percorso ) || '' === $resto ? $percorso : "$percorso?$resto" );
	}

	public static function titolo_da( string $percorso ): string {
		return ucfirst( trim( str_replace( '-', ' ', rawurldecode( basename( $percorso ) ) ) ) ) ?: 'Pagina';
	}

	public static function data( string $s ): ?string {
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $s, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && $m[1] >= 1995 ? $m[0] : null;
	}
}
