<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/**
 * Il tema ufficiale "Design Scuole Italia" (italia/design-scuole-wordpress-theme) toglie le categorie agli articoli e
 * li divide con la tassonomia "tipologia-articolo"; negli elenchi mostra la descrizione breve al posto del riassunto.
 * Circolari e documenti chiedono dati che il vecchio sito non dà (numero, tipologia, destinatari): non si inventano.
 */
class Tema {

	private const TASSONOMIA  = 'tipologia-articolo';
	private const DESCRIZIONE = '_dsi_articolo_descrizione';

	public static function scuole(): bool {
		return taxonomy_exists( self::TASSONOMIA ) && is_object_in_taxonomy( 'post', self::TASSONOMIA );
	}

	public static function completa( int $id, string $testo ): void {
		if ( ! self::scuole() ) {
			return;
		}
		$notizie = get_term_by( 'name', 'Notizie', self::TASSONOMIA );
		wp_set_object_terms( $id, $notizie ? $notizie->term_id : 'Notizie', self::TASSONOMIA );
		$breve = Html::piano( $testo );
		// La descrizione può avere al massimo 160 caratteri: si taglia fra due parole.
		if ( mb_strlen( $breve ) > 160 ) {
			$breve = rtrim( (string) preg_replace( '/\s+\S*$/u', '', mb_substr( $breve, 0, 160 ) ), ' ,;:.-' ) . '…';
		}
		update_post_meta( $id, self::DESCRIZIONE, wp_slash( $breve ) );
	}
}
