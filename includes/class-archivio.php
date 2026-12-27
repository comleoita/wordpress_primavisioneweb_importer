<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/**
 * Dove il plugin tiene ciò che gli serve: l'andamento dell'importazione in un'opzione, l'elenco delle pagine trovate
 * in una tabella. Il legame con il vecchio indirizzo sta invece insieme a ogni contenuto, fra i suoi metadati: così
 * sparisce con lui e i rinvii non restano mai a vuoto.
 */
class Archivio {

	private const VERSIONE_TABELLA = '1';

	public const OPZIONE = 'ipvw_stato';
	public const FERMA   = 'ipvw_ferma';

	public const CHIAVE       = '_ipvw_chiave';
	public const IMPORTAZIONE = '_ipvw_importazione';
	public const IMPRONTA     = '_ipvw_impronta';
	public const SEZIONE      = '_ipvw_sezione';

	public static function tabella(): string {
		global $wpdb;
		return $wpdb->prefix . 'ipvw_voci';
	}

	/** Crea o aggiorna la tabella. */
	public static function prepara(): void {
		global $wpdb;
		if ( get_option( 'ipvw_tabella' ) === self::VERSIONE_TABELLA ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::tabella() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			chiave char(40) NOT NULL,
			url text NOT NULL,
			tipo varchar(10) NOT NULL,
			titolo text NOT NULL,
			data date DEFAULT NULL,
			dati longtext,
			lavoro longtext,
			stato varchar(12) NOT NULL,
			tentativi tinyint(3) unsigned NOT NULL DEFAULT 0,
			nota text,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY chiave (chiave),
			KEY stato (stato)
			) " . $wpdb->get_charset_collate()
		);
		update_option( 'ipvw_tabella', self::VERSIONE_TABELLA, false );
	}

	/** L'importazione in corso, letta ogni volta dal database perché un'altra richiesta può averla cambiata. */
	public static function stato(): ?array {
		wp_cache_delete( self::OPZIONE, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$s = get_option( self::OPZIONE );
		return is_array( $s ) ? $s : null;
	}

	public static function salva_stato( array $s ): void {
		update_option( self::OPZIONE, $s, false );
	}

	public static function svuota(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::tabella() ); // phpcs:ignore WordPress.DB.PreparedSQL
		delete_option( self::OPZIONE );
		delete_option( self::FERMA );
	}

	/** Esegue il lavoro solo se nessun altro lo sta già facendo; il blocco cade da solo se la richiesta si interrompe. */
	public static function in_esclusiva( callable $lavoro, int $attesa = 0 ): bool {
		global $wpdb;
		$nome = 'ipvw_' . md5( DB_NAME . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $nome, $attesa ) ) ) {
			return false;
		}
		try {
			$lavoro();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $nome ) );
		}
		return true;
	}

	/**
	 * Aggiunge una voce trovata o ne aggiorna i dati, senza toccare quelle già scelte o copiate.
	 *
	 * @param array{chiave: string, url: string, tipo: string, titolo: string, data: ?string, dati: array} $v
	 */
	public static function segna( array $v ): void {
		global $wpdb;
		$riga  = array(
			'url'    => mb_substr( $v['url'], 0, 2000 ),
			'tipo'   => $v['tipo'],
			'titolo' => mb_substr( $v['titolo'], 0, 1000 ),
			'data'   => $v['data'],
			'dati'   => wp_json_encode( $v['dati'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ),
		);
		$stato = $wpdb->get_var( $wpdb->prepare( 'SELECT stato FROM ' . self::tabella() . ' WHERE chiave = %s', $v['chiave'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( null === $stato ) {
			$riga += array(
				'chiave' => $v['chiave'],
				'stato'  => 'trovata',
			);
			$wpdb->insert( self::tabella(), $riga );
		} elseif ( in_array( $stato, array( 'trovata', 'errore', 'vuota' ), true ) ) {
			$wpdb->update( self::tabella(), $riga, array( 'chiave' => $v['chiave'] ) );
		}
	}

	/** @param array<string, mixed> $campi */
	public static function aggiorna( int $id, array $campi ): void {
		global $wpdb;
		foreach ( array( 'dati', 'lavoro' ) as $k ) {
			if ( isset( $campi[ $k ] ) ) {
				$campi[ $k ] = wp_json_encode( $campi[ $k ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
			}
		}
		$wpdb->update( self::tabella(), $campi, array( 'id' => $id ) );
	}

	/** La prossima voce in questo stato. Quelle che hanno già dato problemi vanno in fondo. */
	public static function prossima( string $stato ): ?array {
		global $wpdb;
		$v = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabella() . ' WHERE stato = %s ORDER BY tentativi, id LIMIT 1', $stato ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $v ) {
			return null;
		}
		$v['id']        = (int) $v['id'];
		$v['tentativi'] = (int) $v['tentativi'];
		$v['post_id']   = (int) $v['post_id'];
		$v['dati']      = json_decode( (string) $v['dati'], true ) ?: array();
		$v['lavoro']    = json_decode( (string) $v['lavoro'], true ) ?: null;
		return $v;
	}

	/** @return array<string, array<string, int>> quante voci per tipo e stato */
	public static function conta(): array {
		global $wpdb;
		$n = array(
			'notizia' => array(),
			'pagina'  => array(),
		);
		foreach ( $wpdb->get_results( 'SELECT tipo, stato, COUNT(*) AS n FROM ' . self::tabella() . ' GROUP BY tipo, stato' ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$n[ $r->tipo ][ $r->stato ] = (int) $r->n;
		}
		return $n;
	}

	/** Le voci su cui la scuola deve dare un'occhiata. @return list<object> */
	public static function da_guardare( int $massimo = 500 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT titolo, url, stato, nota, post_id FROM ' . self::tabella() . " WHERE stato IN ('errore', 'vuota') OR (nota IS NOT NULL AND nota <> '' AND stato IN ('copiata', 'collegata')) ORDER BY FIELD(stato, 'errore', 'copiata', 'collegata', 'vuota'), id LIMIT %d", $massimo ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Mette in attesa le voci scelte. @param list<string> $tipi */
	public static function scegli( array $tipi, ?string $dal ): int {
		global $wpdb;
		$n = 0;
		foreach ( array_intersect( array( 'notizia', 'pagina' ), $tipi ) as $tipo ) {
			$sql = $wpdb->prepare( 'UPDATE ' . self::tabella() . " SET stato = 'attesa', nota = NULL, tentativi = 0, lavoro = NULL WHERE stato IN ('trovata', 'errore') AND tipo = %s", $tipo ); // phpcs:ignore WordPress.DB.PreparedSQL
			// La data limita solo le notizie: una pagina vecchia può essere ancora valida.
			if ( $dal && 'notizia' === $tipo ) {
				$sql .= $wpdb->prepare( ' AND (data IS NULL OR data >= %s)', $dal );
			}
			$n += (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return $n;
	}

	/** Il contenuto o il file che ha preso il posto di un vecchio indirizzo; quelli nel cestino non contano. */
	public static function trova( string $chiave ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_status <> 'trash' ORDER BY p.ID LIMIT 1", self::CHIAVE, $chiave ) );
	}

	/** @return list<int> i contenuti di un'importazione, dopo quello indicato */
	public static function contenuti( string $importazione, bool $file, int $dopo = 0, int $quanti = 20, string $stato = '' ): array {
		global $wpdb;
		$tipo = $file ? "p.post_type = 'attachment'" : "p.post_type <> 'attachment'";
		$sql  = $wpdb->prepare( "SELECT DISTINCT p.ID FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND $tipo AND p.ID > %d", self::IMPORTAZIONE, $importazione, $dopo ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $stato ) {
			$sql .= $wpdb->prepare( ' AND p.post_status = %s', $stato );
		}
		return array_map( 'intval', $wpdb->get_col( $sql . $wpdb->prepare( ' ORDER BY p.ID LIMIT %d', $quanti ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function quanti( string $importazione, bool $file, string $stato = '' ): int {
		return count( self::contenuti( $importazione, $file, 0, 1000000, $stato ) );
	}

	/** Riassunto di un contenuto: se cambia, qualcuno lo ha modificato. */
	public static function impronta( int $id ): string {
		global $wpdb;
		$p       = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_excerpt, post_status, post_name, post_parent, post_date FROM $wpdb->posts WHERE ID = %d", $id ), ARRAY_N );
		$termini = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM $wpdb->term_relationships WHERE object_id = %d ORDER BY term_taxonomy_id", $id ) );
		return sha1( wp_json_encode( array( $p, $termini, (int) get_post_thumbnail_id( $id ) ) ) );
	}

	public static function intatto( int $id ): bool {
		return get_post_meta( $id, self::IMPRONTA, true ) === self::impronta( $id ) && ! get_post_meta( $id, '_edit_last', true );
	}

	public static function sigilla( int $id ): void {
		update_post_meta( $id, self::IMPRONTA, self::impronta( $id ) );
	}
}
