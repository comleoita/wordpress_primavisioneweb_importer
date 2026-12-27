<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/** Porta immagini e documenti nella libreria dei media, con i controlli che WordPress fa sui file caricati a mano. */
class Media {

	private const IMMAGINI = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
		'avif'         => 'image/avif',
	);

	private const DOCUMENTI = array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'rtf'  => 'application/rtf',
		'xls'  => 'application/vnd.ms-excel',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
		'csv'  => 'text/csv',
		'txt'  => 'text/plain',
		'ppt'  => 'application/vnd.ms-powerpoint',
		'pps'  => 'application/vnd.ms-powerpoint',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'ppsx' => 'application/vnd.openxmlformats-officedocument.presentationml.slideshow',
		'odp'  => 'application/vnd.oasis.opendocument.presentation',
		'zip'  => 'application/zip',
		'ics'  => 'text/calendar',
		'mp3'  => 'audio/mpeg',
		// I documenti firmati digitalmente, frequenti nelle scuole: WordPress da solo non li accetta.
		'p7m'  => 'application/pkcs7-mime',
	);

	/** Estensioni riconosciute ma da non copiare: si vedono dal nome, prima di scaricare. */
	private const RIFIUTATE = 'mp4|m4v|mov|avi|mkv|webm|wmv|mpg|mpeg|flv|3gp|ogg|ogv|wav|wma|m4a|exe|msi|bat|cmd|com|js|jar|apk|dmg|iso|rar|7z|gz|tar|htm|html|php|svg|swf|heic|bmp|tif|tiff|psd|mdb|accdb|pub|gdoc|gsheet';

	/** @return list<string> */
	public static function estensioni(): array {
		return explode( '|', implode( '|', array_keys( self::IMMAGINI + self::DOCUMENTI ) ) );
	}

	/** L'estensione, solo se è una di quelle conosciute: "Circolare n.36" non ne ha. */
	public static function estensione( string $nome ): string {
		$tutte = implode( '|', self::estensioni() ) . '|' . self::RIFIUTATE;
		return preg_match( "/\\.($tutte)$/i", trim( $nome ), $m ) ? strtolower( $m[1] ) : '';
	}

	/** Il nome del file scritto nell'indirizzo; vuoto se l'indirizzo dice solo un numero. */
	public static function nome_da( string $url ): string {
		$nome = strtok( Html::utf8( rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) ), '&' ) ?: '';
		return 'tools.php' === $nome ? '' : $nome;
	}

	public static function massimo(): int {
		/** Peso massimo, in byte, di un file da copiare. */
		return (int) apply_filters( 'ipvw_massimo_file', 64 * MB_IN_BYTES );
	}

	/**
	 * Copia un file e restituisce il numero dell'allegato. Se è già stato copiato si usa quello.
	 *
	 * @param array{url: string, nome: string, immagine: bool, alt?: string} $f
	 * @throws Errore Se il file non c'è, non è ammesso o non si riesce a leggere.
	 */
	public static function copia( array $f, array $stato, string $titolo ): int {
		$chiave = Lettore::chiave( $f['url'], $stato['indirizzo'] );
		$gia    = Archivio::trova( $chiave );
		if ( $gia ) {
			return $gia;
		}
		$ammesse = $f['immagine'] ? self::IMMAGINI : self::IMMAGINI + self::DOCUMENTI;
		$suppone = self::estensione( $f['nome'] ) ?: self::estensione( self::nome_da( $f['url'] ) );
		self::controlla( $suppone, $ammesse );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$temp = wp_tempnam( 'ipvw' );
		if ( ! $temp ) {
			throw new Errore( 'Il server non riesce a creare file temporanei.' );
		}
		try {
			$r = Rete::prendi( $f['url'], self::massimo(), 25, $temp );
			if ( 404 === $r['stato'] || 410 === $r['stato'] ) {
				throw new Errore( 'Nel vecchio sito non c\'è più.' );
			}
			if ( 200 !== $r['stato'] || ! filesize( $temp ) ) {
				throw new Errore( 'Il vecchio sito non lo fornisce.' );
			}
			$est = self::estensione( $f['nome'] ) ?: self::estensione( $r['nome'] ) ?: self::dal_contenuto( $temp );
			self::controlla( $est, $ammesse );
			$nome  = trim( '' !== $f['nome'] ? $f['nome'] : $r['nome'] );
			// "Avviso+di+selezione.pdf": i nomi negli indirizzi hanno a volte un più al posto degli spazi.
			$nome  = str_contains( $nome, ' ' ) ? $nome : str_replace( '+', ' ', $nome );
			$senza = trim( (string) preg_replace( '/\.' . preg_quote( $est, '/' ) . '$/i', '', $nome ) );
			// "documento.pdf.p7m": il nome interno serve a chi apre il file firmato.
			$base  = mb_substr( $senza ?: $titolo, 0, 120 );
			$carta = array(
				'name'     => sanitize_file_name( remove_accents( $base ) . ".$est" ),
				'tmp_name' => $temp,
			);
			$dati  = array(
				'post_title'  => wp_slash( $f['immagine'] ? $titolo : $base ),
				// Con il nome ricavato dal titolo, un'immagine occuperebbe l'indirizzo della pagina che la contiene.
				'post_name'   => 'file-' . substr( $chiave, 0, 12 ),
				'post_author' => $stato['autore'],
				'meta_input'  => array(
					Archivio::CHIAVE       => $chiave,
					Archivio::IMPORTAZIONE => $stato['id'],
				),
			);
			if ( $f['immagine'] ) {
				$dati['meta_input']['_wp_attachment_image_alt'] = wp_slash( ( $f['alt'] ?? '' ) ?: $titolo );
			}
			$tipi = static fn( $m ) => self::tipi( (array) $m, $ammesse );
			add_filter( 'upload_mimes', $tipi, 9999 );
			$id = media_handle_sideload( $carta, 0, null, $dati );
			remove_filter( 'upload_mimes', $tipi, 9999 );
			if ( is_wp_error( $id ) ) {
				$perche = wp_strip_all_tags( $id->get_error_message() );
				// phpcs:ignore WordPress.WP.I18n -- è un messaggio di WordPress, che qui si confronta soltanto.
				if ( __( 'Sorry, you are not allowed to upload this file type.' ) === $perche ) {
					throw new Errore( 'Il contenuto non corrisponde al tipo di file: forse nel vecchio sito è danneggiato.' );
				}
				throw new Errore( 'WordPress non riesce a salvarlo (' . rtrim( $perche, '. ' ) . ').' );
			}
			return $id;
		} finally {
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
		}
	}

	private static function controlla( string $est, array $ammesse ): void {
		if ( '' !== $est && ! in_array( $est, explode( '|', implode( '|', array_keys( $ammesse ) ) ), true ) ) {
			throw new Errore( "I file .$est non si copiano: va portato a mano, se serve ancora." );
		}
	}

	/** Durante la copia valgono solo i tipi del nostro elenco; in una rete di siti decide chi la gestisce. */
	private static function tipi( array $wordpress, array $ammesse ): array {
		$tipi = array_intersect_key( $wordpress, $ammesse ) + array_intersect_key( $ammesse, array( 'jpg|jpeg|jpe' => 1 ) + array_flip( explode( '|', implode( '|', array_keys( $wordpress ) ) ) ) );
		if ( isset( $ammesse['p7m'] ) && ! is_multisite() ) {
			$tipi['p7m'] = $ammesse['p7m'];
		}
		return $tipi;
	}

	/** Se nessuno dice che file è, lo dice il contenuto. */
	private static function dal_contenuto( string $file ): string {
		$tipo = function_exists( 'mime_content_type' ) ? (string) mime_content_type( $file ) : '';
		$est  = array_search( $tipo, self::IMMAGINI + self::DOCUMENTI, true );
		if ( ! $est || 'text/plain' === $tipo ) {
			throw new Errore( 'Non si capisce che tipo di file sia.' );
		}
		return strtok( $est, '|' );
	}
}
