<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/** Chi arriva da un vecchio indirizzo trova il contenuto nuovo, se è pubblicato. */
class Rinvii {

	public static function registra(): void {
		// Prima di WordPress, che altrimenti prova a indovinare una pagina dal nome simile.
		add_action( 'template_redirect', array( self::class, 'rinvia' ), 0 );
	}

	public static function rinvia(): void {
		// Un vecchio indirizzo può somigliare a quello di un file della libreria: in quel caso vale il rinvio.
		if ( ! ( is_404() || is_attachment() ) || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$dove = self::per( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		if ( $dove ) {
			// La libreria dei media può stare su un altro dominio, che wp_safe_redirect() rifiuterebbe: l'indirizzo è di WordPress.
			wp_redirect( $dove, 301, 'Importa da Prima Visione Web' ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
	}

	/** Dove si trova ora l'indirizzo chiesto. Ciò che è in bozza non si rivela. */
	public static function per( string $richiesta ): ?string {
		$p = (string) wp_parse_url( $richiesta, PHP_URL_PATH );
		if ( ! preg_match( '#/(pagine|panoramica)/.|/tools\.php$#', $p ) ) {
			return null;
		}
		$casa = home_url();
		// Se WordPress è in una sottocartella, il vecchio percorso viene dopo.
		$cartella = rtrim( (string) wp_parse_url( $casa, PHP_URL_PATH ), '/' );
		if ( '' !== $cartella && str_starts_with( $richiesta, "$cartella/" ) ) {
			$richiesta = substr( $richiesta, strlen( $cartella ) );
		}
		$id = Archivio::trova( Lettore::chiave( 'http://vecchio.sito' . $richiesta, 'http://vecchio.sito' ) );
		if ( ! $id ) {
			return null;
		}
		if ( 'attachment' === get_post_type( $id ) ) {
			$contiene = wp_get_post_parent_id( $id );
			$dove     = ! $contiene || 'publish' === get_post_status( $contiene ) ? wp_get_attachment_url( $id ) : false;
		} else {
			$dove = 'publish' === get_post_status( $id ) ? get_permalink( $id ) : false;
		}
		// La pagina nuova può avere lo stesso indirizzo di quella vecchia: rinviare girerebbe a vuoto.
		$uguale = fn( $u ) => untrailingslashit( rawurldecode( (string) wp_parse_url( $u, PHP_URL_PATH ) ) );
		return $dove && $uguale( $dove ) !== $uguale( $cartella . $richiesta ) ? $dove : null;
	}
}
