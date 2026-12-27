<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/**
 * Legge pagine e file del vecchio sito.
 *
 * WordPress non deve diventare un modo per raggiungere la rete interna della scuola: oltre ai controlli di
 * wp_safe_remote_get() si accettano solo indirizzi pubblici, si controlla ogni rinvio e la connessione usa proprio
 * l'indirizzo controllato.
 */
class Rete {

	private const RINVII = 4;

	/** Reti non pubbliche che PHP non riconosce da solo. */
	private const VIETATE = '/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|192\.0\.0\.|198\.1[89]\.|2(2[4-9]|3\d)\.)/';

	/** Secondi fra una richiesta e l'altra, per non affaticare il vecchio sito. */
	private const PAUSA = 0.3;

	/** @var float */
	private static $ultima = 0.0;

	/** @var array<string, string> indirizzi già controllati in questa richiesta */
	private static $noti = array();

	/**
	 * @param string|null $file Se indicato, il contenuto si scrive in questo file invece di tenerlo in memoria.
	 * @return array{url: string, stato: int, corpo: string, nome: string}
	 * @throws Errore Se non si riesce a leggere.
	 */
	public static function prendi( string $url, int $massimo = 10485760, int $secondi = 15, ?string $file = null ): array {
		for ( $i = 0; $i <= self::RINVII; $i++ ) {
			$url   = self::codifica( $url );
			$fissa = self::fissa( $url );
			self::aspetta();
			add_action( 'http_api_curl', $fissa );
			$r = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => $secondi,
					'redirection'         => 0,
					'limit_response_size' => $massimo + 1,
					'user-agent'          => 'Mozilla/5.0 (compatible; ImportaPrimaVisioneWeb/' . VERSIONE . ')',
					'stream'              => null !== $file,
					'filename'            => $file,
				)
			);
			remove_action( 'http_api_curl', $fissa );
			self::$ultima = microtime( true );
			if ( is_wp_error( $r ) ) {
				throw new Errore( 'Il vecchio sito non risponde.', Errore::PASSEGGERO );
			}
			$stato = (int) wp_remote_retrieve_response_code( $r );
			$verso = wp_remote_retrieve_header( $r, 'location' );
			$verso = is_array( $verso ) ? end( $verso ) : $verso;
			if ( $stato >= 300 && $stato < 400 && $verso ) {
				$url = \WP_Http::make_absolute_url( $verso, $url );
				continue;
			}
			if ( 429 === $stato || $stato >= 500 ) {
				throw new Errore( "Il vecchio sito è in difficoltà (errore $stato).", Errore::PASSEGGERO );
			}
			$corpo = null === $file ? wp_remote_retrieve_body( $r ) : '';
			clearstatcache();
			if ( ( null === $file ? strlen( $corpo ) : (int) filesize( $file ) ) > $massimo ) {
				throw new Errore( 'È troppo grande (più di ' . size_format( $massimo ) . ').' );
			}
			$disposizione = wp_remote_retrieve_header( $r, 'content-disposition' );
			return array(
				'url'   => $url,
				'stato' => $stato,
				'corpo' => $corpo,
				'nome'  => self::nome( is_array( $disposizione ) ? end( $disposizione ) : $disposizione, $url ),
			);
		}
		throw new Errore( 'L\'indirizzo rinvia troppe volte.' );
	}

	/** Il nome del file: quello dichiarato dal server o, se manca, l'ultima parte dell'indirizzo. */
	private static function nome( string $disposizione, string $url ): string {
		if ( preg_match( '/filename\*\s*=\s*UTF-8\'[^\']*\'([^;]+)/i', $disposizione, $m ) ) {
			return Html::utf8( rawurldecode( trim( $m[1], " \"'" ) ) );
		}
		if ( preg_match( '/filename\s*=\s*(?:"([^"]+)"|([^;]+))/i', $disposizione, $m ) ) {
			return Html::utf8( trim( $m[2] ?? $m[1] ) );
		}
		// Le immagini ridotte hanno indirizzi come "123.png&rs=...": conta ciò che viene prima della "&".
		return Html::utf8( rawurldecode( strtok( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '&' ) ?: '' ) );
	}

	/** Lettere accentate e spazi scritti direttamente nell'indirizzo. */
	private static function codifica( string $url ): string {
		return (string) preg_replace_callback( '/[^\x21-\x7E]/', fn( $m ) => rawurlencode( $m[0] ), trim( $url ) );
	}

	private static function aspetta(): void {
		/** Pausa in secondi fra due richieste al vecchio sito. */
		$pausa  = (float) apply_filters( 'ipvw_pausa', self::PAUSA );
		$ancora = self::$ultima + $pausa - microtime( true );
		if ( $ancora > 0 ) {
			usleep( (int) min( 5000000, $ancora * 1000000 ) );
		}
	}

	/**
	 * Controlla che l'indirizzo sia pubblico e prepara la connessione proprio verso quello controllato.
	 *
	 * @throws Errore Se l'indirizzo non va bene.
	 */
	private static function fissa( string $url ): callable {
		$p      = wp_parse_url( $url );
		$p      = is_array( $p ) ? $p : array();
		$schema = strtolower( $p['scheme'] ?? '' );
		$host   = strtolower( $p['host'] ?? '' );
		$porta  = $p['port'] ?? ( 'https' === $schema ? 443 : 80 );
		if ( ! in_array( $schema, array( 'http', 'https' ), true ) || ! in_array( $porta, array( 80, 443 ), true ) || isset( $p['user'] ) || ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			throw new Errore( 'L\'indirizzo non è valido.' );
		}
		if ( ! isset( self::$noti[ $host ] ) ) {
			if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
				$ip = array( $host );
			} else {
				/** Indirizzi IP di un nome: serve alle prove automatiche. */
				$ip = (array) apply_filters( 'ipvw_ip', gethostbynamel( $host ) ?: array(), $host );
			}
			if ( ! $ip ) {
				throw new Errore( 'Questo indirizzo non esiste o non è raggiungibile.', Errore::PASSEGGERO );
			}
			// Basta un solo indirizzo interno per rifiutare tutto.
			if ( array_filter( $ip, fn( $x ) => ! self::pubblico( $x ) ) ) {
				throw new Errore( 'L\'indirizzo porta a una rete interna e non si può usare.' );
			}
			self::$noti[ $host ] = $ip[0];
		}
		$riga = "$host:$porta:" . self::$noti[ $host ];
		return static function ( $curl ) use ( $riga ) {
			curl_setopt( $curl, CURLOPT_RESOLVE, array( $riga ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
	}

	public static function pubblico( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) && ! preg_match( self::VIETATE, $ip );
	}
}
