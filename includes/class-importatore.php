<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

use DOMElement;

defined( 'ABSPATH' ) || exit;

/**
 * Trasferisce in WordPress i contenuti del vecchio sito.
 *
 * Lavora a piccoli passi e salva dopo ognuno: un passo legge una pagina o copia un solo file. Così anche una pagina
 * con cento allegati non supera i limiti di tempo del server, e si può riprendere in qualunque momento.
 *
 * Fasi: ricerca → pronta → copia → collega → finita; a richiesta pubblica (che poi ripassa da collega) e annulla.
 */
class Importatore {

	/** Dopo tante prove si va avanti senza quella pagina o quel file, altrimenti la copia non finirebbe mai. */
	private const PROVE = 3;

	private const CRON = 'ipvw_prosegui';

	private const AL_LAVORO = array( 'ricerca', 'copia', 'collega', 'pubblica', 'annulla' );

	public static function registra(): void {
		add_action( self::CRON, array( self::class, 'da_cron' ) );
		add_filter(
			'cron_schedules',
			static function ( $s ) {
				$s['ipvw_minuto'] = array(
					'interval' => MINUTE_IN_SECONDS,
					'display'  => 'Ogni minuto',
				);
				return $s;
			}
		);
	}

	/** Mentre c'è lavoro da fare si prosegue anche a pagina chiusa, con le visite al sito. */
	private static function avvia_cron(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 2 * MINUTE_IN_SECONDS, 'ipvw_minuto', self::CRON );
		}
	}

	public static function ferma_cron(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function da_cron(): void {
		self::avanza( 20 );
	}

	public static function in_corso( ?array $s ): bool {
		return $s && ! $s['pausa'] && in_array( $s['fase'], self::AL_LAVORO, true );
	}

	/**
	 * Apre il sito, controlla che sia realizzato con Prima Visione Web e prepara la ricerca.
	 *
	 * @throws Errore Se il sito non si può importare.
	 */
	public static function apri( string $indirizzo, int $autore ): void {
		$indirizzo = trim( $indirizzo );
		if ( Archivio::stato() ) {
			throw new Errore( 'C\'è già un\'importazione: chiudila prima di cominciarne un\'altra.' );
		}
		if ( '' === $indirizzo ) {
			throw new Errore( 'Scrivi l\'indirizzo del vecchio sito.' );
		}
		$home   = null;
		$errore = null;
		// Senza https:// si prova prima quello sicuro.
		foreach ( preg_match( '#^https?://#i', $indirizzo ) ? array( $indirizzo ) : array( "https://$indirizzo", "http://$indirizzo" ) as $url ) {
			try {
				$home = Rete::prendi( $url );
				break;
			} catch ( Errore $e ) {
				$errore = $e;
			}
		}
		if ( ! $home ) {
			throw $errore;
		}
		if ( 200 !== $home['stato'] ) {
			throw new Errore( "Il sito ha risposto con l'errore {$home['stato']}." );
		}
		if ( ! Lettore::riconosce( $home['corpo'] ) ) {
			throw new Errore( 'Questo sito non sembra realizzato con Prima Visione Web.' );
		}
		$p    = wp_parse_url( $home['url'] );
		$base = $p['scheme'] . '://' . $p['host'];
		if ( Html::stesso_sito( $base, home_url() ) ) {
			throw new Errore( 'Questo è l\'indirizzo di WordPress: serve quello del vecchio sito.' );
		}
		Archivio::prepara();
		Archivio::svuota();
		Archivio::salva_stato(
			array(
				'id'        => wp_generate_password( 12, false ),
				'indirizzo' => $base,
				'autore'    => $autore,
				'fase'      => 'ricerca',
				'pausa'     => false,
				'messaggio' => '',
				'cursore'   => null,
				'scelte'    => null,
				'totale'    => 0,
				'muti'      => 0,
				'dopo'      => 0,
				'tenuti'    => 0,
			)
		);
		self::avvia_cron();
	}

	/** Cambia fase su richiesta della scuola. Se un passo è in corso aspetta che finisca. */
	private static function cambia( array $da, callable $come ): void {
		$fatto = false;
		$esito = Archivio::in_esclusiva(
			function () use ( $da, $come, &$fatto ) {
				$s = Archivio::stato();
				if ( ! $s || ! in_array( $s['fase'], $da, true ) || self::in_corso( $s ) ) {
					return;
				}
				$nuovo = $come( $s );
				if ( $nuovo ) {
					delete_option( Archivio::FERMA );
					Archivio::salva_stato( array_merge( $s, array( 'pausa' => false, 'messaggio' => '', 'muti' => 0 ), $nuovo ) );
					self::avvia_cron();
				}
				$fatto = true;
			},
			10
		);
		if ( ! $esito || ! $fatto ) {
			throw new Errore( 'C\'è un lavoro in corso: fermalo o aspetta che finisca.' );
		}
	}

	/** Torna a guardare il vecchio sito: aggiunge ciò che è nuovo, senza toccare ciò che è già stato copiato. */
	public static function cerca(): void {
		self::cambia( array( 'pronta', 'finita' ), fn() => array( 'fase' => 'ricerca', 'cursore' => null ) );
	}

	/** @param array{tipi: list<string>, dal: ?string, stato: string} $scelte */
	public static function copia_scelti( array $scelte ): void {
		self::cambia(
			array( 'pronta', 'finita' ),
			function () use ( $scelte ) {
				$n = Archivio::scegli( $scelte['tipi'], $scelte['dal'] );
				if ( ! $n ) {
					throw new Errore( 'Con queste scelte non c\'è niente da copiare.' );
				}
				return array(
					'fase'   => 'copia',
					'scelte' => $scelte,
					'totale' => $n,
				);
			}
		);
	}

	public static function riprendi(): void {
		self::cambia( self::AL_LAVORO, fn() => array( 'pausa' => false ) );
	}

	public static function pubblica(): void {
		self::cambia( array( 'finita' ), fn() => array( 'fase' => 'pubblica', 'dopo' => 0 ) );
	}

	public static function annulla(): void {
		self::cambia(
			array( 'pronta', 'finita', 'ricerca', 'copia', 'collega', 'pubblica', 'annulla' ),
			fn( $s ) => array(
				'fase'   => 'annulla',
				'passo'  => 'guarda',
				'dopo'   => 0,
				'tenuti' => 0,
				'totale' => Archivio::quanti( $s['id'], false ) + Archivio::quanti( $s['id'], true ),
			)
		);
	}

	/** Dimentica l'elenco delle pagine e lascia tutto ciò che è stato copiato, rinvii compresi. */
	public static function chiudi(): void {
		self::cambia(
			array( 'pronta', 'finita' ),
			function () {
				Archivio::svuota();
				return null;
			}
		);
		self::ferma_cron();
	}

	/** Chiede di fermarsi: vale dal passo successivo, chiunque lo stia eseguendo. */
	public static function ferma(): void {
		update_option( Archivio::FERMA, 1, false );
		Archivio::in_esclusiva( array( self::class, 'ascolta_ferma' ) );
	}

	/** @internal */
	public static function ascolta_ferma(): bool {
		wp_cache_delete( Archivio::FERMA, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( ! get_option( Archivio::FERMA ) ) {
			return false;
		}
		delete_option( Archivio::FERMA );
		$s = Archivio::stato();
		if ( self::in_corso( $s ) ) {
			$s['pausa']     = true;
			$s['messaggio'] = 'Hai fermato il lavoro. Puoi riprenderlo quando vuoi.';
			Archivio::salva_stato( $s );
		}
		self::ferma_cron();
		return true;
	}

	/** Prosegue per qualche secondo. Se un'altra richiesta sta già lavorando non fa nulla e risponde no. */
	public static function avanza( int $secondi = 8 ): bool {
		return Archivio::in_esclusiva(
			function () use ( $secondi ) {
				ignore_user_abort( true );
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
				// Come gli altri importatori: niente avvisi ad altri siti e niente revisioni per ciò che si sta copiando.
				if ( ! defined( 'WP_IMPORTING' ) ) {
					define( 'WP_IMPORTING', true );
				}
				$zero = '__return_zero';
				add_filter( 'wp_revisions_to_keep', $zero, 9999 );
				$fine = microtime( true ) + $secondi;
				do {
					$s = self::ascolta_ferma() ? null : Archivio::stato();
					if ( ! self::in_corso( $s ) ) {
						self::ferma_cron();
						break;
					}
					$s = self::passo( $s );
					if ( $s ) {
						Archivio::salva_stato( $s );
					}
				} while ( microtime( true ) < $fine );
				remove_filter( 'wp_revisions_to_keep', $zero, 9999 );
			}
		);
	}

	private static function passo( array $s ): ?array {
		switch ( $s['fase'] ) {
			case 'ricerca':
				return self::ricerca( $s );
			case 'copia':
				return self::copia( $s );
			case 'collega':
				return self::collega( $s );
			case 'pubblica':
				return self::pubblica_passo( $s );
			default:
				return self::annulla_passo( $s );
		}
	}

	// ---- Ricerca ----

	private static function ricerca( array $s ): array {
		try {
			if ( null === $s['cursore'] ) {
				$s['cursore'] = self::cerca_pagine( $s );
			} elseif ( $s['cursore']['mesi'] ) {
				list( $archivio, $mese ) = $s['cursore']['mesi'][0];
				self::cerca_mese( $s, $archivio, $mese );
				array_shift( $s['cursore']['mesi'] );
			} else {
				$s['cursore'] = null;
				$s['fase']    = 'pronta';
			}
			$s['muti'] = 0;
		} catch ( Errore $e ) {
			// Il passo si ripete da capo, senza doppioni.
			if ( ! $e->passeggero() || ++$s['muti'] >= self::PROVE ) {
				$s = self::in_pausa( $s, $e->getMessage() );
			}
		}
		return $s;
	}

	/** Le pagine della mappa e del menu, e i mesi degli archivi da leggere dopo. */
	private static function cerca_pagine( array $s ): array {
		$robots = Rete::prendi( $s['indirizzo'] . '/robots.txt' );
		$regole = 200 === $robots['stato'] ? Lettore::robots( $robots['corpo'] ) : array();
		$menu   = Lettore::menu( self::testo( $s, '/' ) );
		$mappa  = Rete::prendi( $s['indirizzo'] . '/sitemap.xml' );
		$pagine = ( 200 === $mappa['stato'] ? Lettore::mappa( $mappa['corpo'] ) : array() ) + array_fill_keys( array_keys( $menu ), null );
		$mesi   = array();
		foreach ( array_keys( Lettore::ARCHIVI ) as $archivio ) {
			$r = Lettore::ammesso( $regole, "/$archivio" ) ? Rete::prendi( "{$s['indirizzo']}/$archivio" ) : null;
			if ( $r && 200 === $r['stato'] ) {
				foreach ( Lettore::mesi( Html::utf8( $r['corpo'] ), $archivio ) as $mese ) {
					$mesi[] = array( $archivio, $mese );
				}
			}
		}
		if ( ! $pagine && ! $mesi ) {
			throw new Errore( 'Non trovo l\'elenco delle pagine del vecchio sito.' );
		}
		foreach ( $pagine as $percorso => $data ) {
			if ( Lettore::ammesso( $regole, $percorso ) ) {
				self::segna( $s, $percorso, 'pagina', Lettore::titolo_da( $percorso ), $data, isset( $menu[ $percorso ] ) ? array( 'menu' => $menu[ $percorso ] ) : array() );
			}
		}
		return array(
			'mesi'   => $mesi,
			'quanti' => count( $mesi ),
			'regole' => $regole,
			'mappa'  => array_filter( $pagine ),
			'menu'   => $menu,
			'visti'  => array(),
		);
	}

	private static function cerca_mese( array &$s, string $archivio, string $mese ): void {
		$c = &$s['cursore'];
		foreach ( Lettore::elenco( self::testo( $s, "/$archivio?date=$mese" ) ) as $percorso => $v ) {
			// Una pagina può comparire in più elenchi: vale il primo, cioè le notizie.
			if ( isset( $c['visti'][ $percorso ] ) || ! Lettore::ammesso( $c['regole'], $percorso ) ) {
				continue;
			}
			$c['visti'][ $percorso ] = 1;
			// Le pagine aperte dal menu restano pagine, anche se la scuola le ha annunciate fra le notizie.
			$menu     = $c['menu'][ $percorso ] ?? null;
			$tipo     = $menu ? 'pagina' : Lettore::ARCHIVI[ $archivio ];
			$modifica = $c['mappa'][ $percorso ] ?? null;
			$dati     = array_filter(
				array(
					'menu'      => $menu,
					'copertina' => $v['copertina'],
					'alt'       => $v['alt'],
				)
			);
			self::segna( $s, $percorso, $tipo, $v['titolo'] ?: Lettore::titolo_da( $percorso ), 'pagina' === $tipo && $modifica ? $modifica : Lettore::data_notizia( $mese, $modifica ), $dati );
		}
	}

	private static function segna( array $s, string $percorso, string $tipo, string $titolo, ?string $data, array $dati ): void {
		$url = $s['indirizzo'] . $percorso;
		Archivio::segna(
			array(
				'chiave' => Lettore::chiave( $url, $s['indirizzo'] ),
				'url'    => $url,
				'tipo'   => $tipo,
				'titolo' => $titolo,
				'data'   => $data,
				'dati'   => $dati,
			)
		);
	}

	/** Legge una pagina del vecchio sito, che deve esistere. */
	private static function testo( array $s, string $percorso ): string {
		$r = Rete::prendi( preg_match( '#^https?://#', $percorso ) ? $percorso : $s['indirizzo'] . $percorso );
		if ( 200 !== $r['stato'] ) {
			throw new Errore( in_array( $r['stato'], array( 404, 410 ), true ) ? 'La pagina non esiste più nel vecchio sito.' : "Il vecchio sito ha risposto con l'errore {$r['stato']}." );
		}
		return Html::utf8( $r['corpo'] );
	}

	private static function in_pausa( array $s, string $perche ): array {
		$s['pausa']     = true;
		$s['muti']      = 0;
		$s['messaggio'] = $perche . ' Il lavoro è in pausa: niente è andato perso, puoi riprenderlo fra un po\'.';
		self::ferma_cron();
		return $s;
	}

	// ---- Copia ----

	private static function copia( array $s ): array {
		$v = Archivio::prossima( 'attesa' );
		if ( ! $v ) {
			return self::ricollega( $s );
		}
		try {
			if ( ! $v['lavoro'] ) {
				self::prova( $v );
				self::leggi( $s, $v );
			} else {
				$i = self::prossimo_file( $v['lavoro'] );
				if ( null !== $i ) {
					return self::copia_file( $s, $v, $i );
				}
				self::prova( $v );
				self::crea( $s, $v );
			}
			$s['muti'] = 0;
		} catch ( Errore $e ) {
			if ( $e->passeggero() ) {
				if ( ++$s['muti'] >= self::PROVE ) {
					// Il sito è fermo: la colpa non è di questa pagina, che dopo la pausa ha un'altra possibilità.
					Archivio::aggiorna( $v['id'], array( 'tentativi' => self::PROVE - 1 ) );
					return self::in_pausa( $s, $e->getMessage() );
				}
				if ( $v['tentativi'] + 1 < self::PROVE ) {
					return $s;
				}
			}
			Archivio::aggiorna( $v['id'], array( 'stato' => 'errore', 'nota' => $e->getMessage() ) );
		} catch ( \Throwable $e ) {
			error_log( 'Importa da Prima Visione Web: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			Archivio::aggiorna( $v['id'], array( 'stato' => 'errore', 'nota' => 'Questa pagina non si riesce a copiare.' ) );
		}
		return $s;
	}

	/** Conta la prova prima di cominciare: se il server si interrompe a metà, il conto resta. */
	private static function prova( array $v ): void {
		if ( $v['tentativi'] >= self::PROVE ) {
			throw new Errore( 'Questa pagina interrompe la copia: va portata a mano.' );
		}
		Archivio::aggiorna( $v['id'], array( 'tentativi' => $v['tentativi'] + 1 ) );
	}

	/** Primo passo: legge la pagina e annota i file da copiare. */
	private static function leggi( array $s, array $v ): void {
		$gia = Archivio::trova( $v['chiave'] );
		if ( $gia && get_post_meta( $gia, Archivio::IMPORTAZIONE, true ) !== $s['id'] ) {
			// Copiata da un'importazione precedente, e forse già sistemata dalla scuola: non si tocca.
			Archivio::aggiorna( $v['id'], array( 'stato' => 'collegata', 'post_id' => $gia, 'nota' => 'C\'era già da un\'importazione precedente: non è stata toccata.' ) );
			return;
		}
		$p    = Lettore::pagina( self::testo( $s, $v['url'] ), $v['url'] );
		$html = Html::semplifica( $p['html'], $v['url'] );
		if ( ! $p['allegati'] && '' === Html::piano( $html ) && ! str_contains( $html, '<img' ) ) {
			Archivio::aggiorna( $v['id'], array( 'stato' => 'vuota', 'nota' => 'Nel vecchio sito questa pagina è vuota: non è stata copiata.' ) );
			return;
		}
		$file     = array();
		$aggiungi = function ( string $url, string $nome, string $uso, string $alt = '' ) use ( &$file ) {
			$file[ $url ] ??= array(
				'url'      => $url,
				'nome'     => $nome,
				'immagine' => in_array( $uso, array( 'copertina', 'testo' ), true ),
				'alt'      => $alt,
				'uso'      => $uso,
			);
		};
		$copertina = isset( $v['dati']['copertina'] ) ? Html::assoluto( $v['dati']['copertina'], $v['url'] ) : null;
		if ( $copertina ) {
			$aggiungi( $copertina, '', 'copertina', $v['dati']['alt'] ?? '' );
		}
		Html::cambia(
			$html,
			fn( DOMElement $e ) => $aggiungi( $e->getAttribute( 'src' ), '', 'testo', $e->getAttribute( 'alt' ) ),
			null
		);
		foreach ( $p['allegati'] as $a ) {
			$aggiungi( $a['url'], $a['nome'], 'allegato' );
		}
		Html::cambia(
			$html,
			null,
			fn( $url ) => Lettore::e_file( $url, $s['indirizzo'] ) ? $aggiungi( $url, '', 'collegamento' ) : null
		);
		Archivio::aggiorna(
			$v['id'],
			array(
				'tentativi' => 0,
				'titolo'    => $p['titolo'] ?: $v['titolo'],
				'dati'      => array( 'madre' => $p['madre'] ) + $v['dati'],
				'lavoro'    => array(
					'html' => $html,
					'file' => array_values( $file ),
				),
			)
		);
	}

	private static function prossimo_file( array $lavoro ): ?int {
		foreach ( $lavoro['file'] as $i => $f ) {
			if ( ! isset( $f['id'] ) && ! isset( $f['nota'] ) ) {
				return $i;
			}
		}
		return null;
	}

	/** Un passo, un file. */
	private static function copia_file( array $s, array $v, int $i ): array {
		$f     = &$v['lavoro']['file'][ $i ];
		$prove = $f['prove'] ?? 0;
		if ( $prove >= self::PROVE ) {
			$f['nota'] = 'Interrompe la copia: va portato a mano.';
			Archivio::aggiorna( $v['id'], array( 'lavoro' => $v['lavoro'] ) );
			return $s;
		}
		$f['prove'] = $prove + 1;
		Archivio::aggiorna( $v['id'], array( 'lavoro' => $v['lavoro'] ) );
		try {
			$f['id']   = Media::copia( $f, $s, $v['titolo'] );
			$s['muti'] = 0;
		} catch ( Errore $e ) {
			if ( $e->passeggero() && ++$s['muti'] >= self::PROVE ) {
				$f['prove'] = self::PROVE - 1;
				$s          = self::in_pausa( $s, $e->getMessage() );
			} elseif ( ! $e->passeggero() || $f['prove'] >= self::PROVE ) {
				$f['nota'] = $e->getMessage();
			}
		} catch ( \Throwable $e ) {
			error_log( 'Importa da Prima Visione Web: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			$f['nota'] = 'Non si riesce a copiare.';
		}
		Archivio::aggiorna( $v['id'], array( 'lavoro' => $v['lavoro'] ) );
		return $s;
	}

	/** Ultimo passo: tutti i file sono pronti, si scrive il contenuto. */
	private static function crea( array $s, array $v ): void {
		$note      = array();
		$copie     = array();
		$allegati  = '';
		$copertina = 0;
		foreach ( $v['lavoro']['file'] as $f ) {
			if ( ! empty( $f['id'] ) && get_post( $f['id'] ) ) {
				$copie[ $f['url'] ] = $f['id'];
				if ( 'copertina' === $f['uso'] ) {
					$copertina = $f['id'];
				} elseif ( 'allegato' === $f['uso'] ) {
					$allegati .= self::riga_allegato( $f );
				}
			} else {
				$nome   = $f['nome'] ?: Media::nome_da( $f['url'] ) ?: 'un file collegato nel testo';
				$nome   = $f['immagine'] ? "l'immagine $nome" : $nome;
				$note[] = "Manca $nome: " . lcfirst( $f['nota'] ?? 'non è stato copiato.' );
			}
		}
		$html = Html::cambia(
			$v['lavoro']['html'],
			function ( DOMElement $e ) use ( $copie, $v ) {
				$id = $copie[ $e->getAttribute( 'src' ) ] ?? 0;
				if ( ! $id ) {
					return false;
				}
				$e->setAttribute( 'src', wp_get_attachment_url( $id ) );
				$e->setAttribute( 'alt', $e->getAttribute( 'alt' ) ?: $v['titolo'] );
				$e->setAttribute( 'class', "wp-image-$id" );
				return true;
			},
			fn( $url ) => isset( $copie[ $url ] ) ? wp_get_attachment_url( $copie[ $url ] ) : null
		);
		if ( $allegati ) {
			$html .= "\n\n<h2>Allegati</h2>\n\n<ul>$allegati</ul>";
		}
		$pagina = 'pagina' === $v['tipo'];
		$data   = min( $v['data'] ? $v['data'] . ' 08:00:00' : current_time( 'mysql' ), current_time( 'mysql' ) );
		$post   = array(
			'post_type'      => $pagina ? 'page' : 'post',
			'post_status'    => $s['scelte']['stato'],
			'post_author'    => $s['autore'],
			'post_title'     => $v['titolo'],
			'post_name'      => sanitize_title( rawurldecode( basename( (string) wp_parse_url( $v['url'], PHP_URL_PATH ) ) ) ),
			'post_content'   => wp_kses_post( trim( $html ) ),
			'post_date'      => $data,
			// Senza questa, pubblicando una bozza WordPress metterebbe la data di oggi.
			'post_date_gmt'  => get_gmt_from_date( $data ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'menu_order'     => $pagina ? (int) ( $v['dati']['menu']['ordine'] ?? 0 ) : 0,
			'meta_input'     => array(
				Archivio::CHIAVE       => $v['chiave'],
				Archivio::IMPORTAZIONE => $s['id'],
			),
		);
		// Se il server si era interrotto dopo averla creata, si completa quella.
		$gia = Archivio::trova( $v['chiave'] );
		if ( $gia ) {
			$post['ID'] = $gia;
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			throw new Errore( 'WordPress non riesce a salvarla: ' . wp_strip_all_tags( $id->get_error_message() ) );
		}
		if ( $copertina ) {
			set_post_thumbnail( $id, $copertina );
		}
		self::assegna_file( $id, $copie );
		if ( ! $pagina ) {
			Tema::completa( $id, $v['lavoro']['html'] );
		}
		Archivio::sigilla( $id );
		Archivio::aggiorna(
			$v['id'],
			array(
				'stato'   => 'copiata',
				'post_id' => $id,
				'nota'    => implode( "\n", array_unique( $note ) ),
				'lavoro'  => array(),
			)
		);
	}

	private static function riga_allegato( array $f ): string {
		$dove = get_attached_file( $f['id'] );
		$tipo = strtoupper( pathinfo( (string) $dove, PATHINFO_EXTENSION ) );
		$peso = $dove && file_exists( $dove ) ? size_format( filesize( $dove ) ) : '';
		return '<li><a href="' . esc_url( wp_get_attachment_url( $f['id'] ) ) . '">' . esc_html( get_post_field( 'post_title', $f['id'], 'raw' ) ) . '</a> (' . esc_html( implode( ', ', array_filter( array( $tipo, $peso ) ) ) ) . ')</li>';
	}

	/** Nella libreria dei media i file risultano caricati nel loro contenuto; quelli condivisi restano al primo. */
	private static function assegna_file( int $id, array $copie ): void {
		global $wpdb;
		foreach ( $copie as $file ) {
			$wpdb->update( $wpdb->posts, array( 'post_parent' => $id ), array( 'ID' => $file, 'post_parent' => 0 ) );
			clean_post_cache( $file );
		}
	}

	// ---- Collegamenti e gerarchia ----

	/** Riparte dai collegamenti: anche quelli copiati prima possono puntare a ciò che è arrivato adesso. */
	private static function ricollega( array $s ): array {
		global $wpdb;
		$wpdb->query( 'UPDATE ' . Archivio::tabella() . " SET stato = 'copiata' WHERE stato = 'collegata' AND post_id > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$s['fase'] = 'collega';
		return $s;
	}

	private static function collega( array $s ): array {
		$v = Archivio::prossima( 'copiata' );
		if ( ! $v ) {
			$s['fase'] = 'finita';
			return $s;
		}
		$id    = $v['post_id'];
		$p     = get_post( $id );
		$campi = array( 'stato' => 'collegata' );
		// Ciò che la scuola ha già modificato non si tocca più.
		if ( $p && get_post_meta( $id, Archivio::IMPORTAZIONE, true ) === $s['id'] && Archivio::intatto( $id ) ) {
			$vecchi = 0;
			$testo  = Html::cambia(
				$p->post_content,
				null,
				function ( $url ) use ( $s, &$vecchi ) {
					$nuovo = self::nuovo( $url, $s );
					if ( null === $nuovo && Html::stesso_sito( $url, $s['indirizzo'] ) ) {
						++$vecchi;
					}
					return $nuovo;
				}
			);
			$madre  = 'page' === $p->post_type ? self::madre( $s, $v, $id ) : 0;
			if ( $testo !== $p->post_content || $madre !== (int) $p->post_parent ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'            => $id,
							'post_content'  => $testo,
							'post_parent'   => $madre,
							'edit_date'     => true,
							'post_date'     => $p->post_date,
							'post_date_gmt' => $p->post_date_gmt,
						)
					)
				);
			}
			Archivio::sigilla( $id );
			$note = array_filter( explode( "\n", (string) $v['nota'] ), fn( $n ) => '' !== $n && ! str_contains( $n, 'ancora al vecchio sito' ) );
			if ( $vecchi ) {
				$note[] = 1 === $vecchi ? 'Un collegamento porta ancora al vecchio sito.' : "$vecchi collegamenti portano ancora al vecchio sito.";
			}
			$campi['nota'] = implode( "\n", $note );
		}
		Archivio::aggiorna( $v['id'], $campi );
		return $s;
	}

	/** Il nuovo indirizzo di un collegamento, o null se resta com'è. */
	private static function nuovo( string $url, array $s ): ?string {
		if ( Html::stesso_sito( $url, $s['indirizzo'] ) ) {
			$id = Archivio::trova( Lettore::chiave( $url, $s['indirizzo'] ) );
		} else {
			// Un collegamento fatto quando la pagina era una bozza: dopo la pubblicazione prende il suo indirizzo.
			$id = str_starts_with( $url, home_url( '/?p' ) ) && preg_match( '/\?(?:p|page_id)=(\d+)$/', $url, $m ) ? (int) $m[1] : 0;
		}
		if ( ! $id || ! get_post( $id ) ) {
			return null;
		}
		if ( 'attachment' === get_post_type( $id ) ) {
			return wp_get_attachment_url( $id ) ?: null;
		}
		return 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( ( 'page' === get_post_type( $id ) ? '/?page_id=' : '/?p=' ) . $id );
	}

	/** La pagina che contiene questa: quella indicata dal vecchio sito oppure la voce del menu. */
	private static function madre( array $s, array $v, int $id ): int {
		$madre = $v['dati']['madre'] ?? null;
		$menu  = $v['dati']['menu'] ?? null;
		if ( $madre ) {
			$sua = Archivio::trova( Lettore::chiave( $madre['url'], $s['indirizzo'] ) );
			if ( $sua && 'page' === get_post_type( $sua ) ) {
				// Due pagine non possono contenersi a vicenda.
				return $sua === $id || in_array( $id, get_post_ancestors( $sua ), true ) ? 0 : $sua;
			}
			if ( str_contains( $madre['url'], '/panoramica/' ) ) {
				return self::sezione( $s, $v, $id, $madre['nome'], $madre['url'] );
			}
		}
		return $menu && '' !== $menu['nome']
			? self::sezione( $s, $v, $id, $menu['nome'], $menu['url'] ? $s['indirizzo'] . $menu['url'] : '' )
			: self::sezione( $s, $v, $id, Lettore::ALTRE, '' );
	}

	/** La pagina che raccoglie quelle di una voce del menu; se non c'è ancora si crea, con l'elenco delle sue pagine. */
	private static function sezione( array $s, array $v, int $id, string $nome, string $url ): int {
		if ( sanitize_title( $nome ) === sanitize_title( $v['titolo'] ) ) {
			return 0;
		}
		global $wpdb;
		$gia = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM $wpdb->posts p
				JOIN $wpdb->postmeta i ON i.post_id = p.ID AND i.meta_key = %s AND i.meta_value = %s
				LEFT JOIN $wpdb->postmeta z ON z.post_id = p.ID AND z.meta_key = %s
				WHERE p.post_type = 'page' AND p.post_status <> 'trash' AND p.ID <> %d AND ( z.meta_value = %s OR ( p.post_parent = 0 AND p.post_title = %s ) )
				ORDER BY z.meta_value IS NULL, p.ID LIMIT 1",
				Archivio::IMPORTAZIONE,
				$s['id'],
				Archivio::SEZIONE,
				$id,
				md5( $nome ),
				$nome
			)
		);
		if ( $gia ) {
			return in_array( $id, get_post_ancestors( $gia ), true ) ? 0 : $gia;
		}
		$nuova = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => 'page',
					'post_status'    => $s['scelte']['stato'],
					'post_author'    => $s['autore'],
					'post_title'     => $nome,
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'menu_order'     => Lettore::ALTRE === $nome ? 999 : (int) ( $v['dati']['menu']['ordine'] ?? 0 ),
					'meta_input'     => array(
						Archivio::IMPORTAZIONE => $s['id'],
						Archivio::SEZIONE      => md5( $nome ),
					),
				)
			),
			true
		);
		if ( is_wp_error( $nuova ) ) {
			return 0;
		}
		if ( $url ) {
			add_post_meta( $nuova, Archivio::CHIAVE, Lettore::chiave( $url, $s['indirizzo'] ) );
		}
		wp_update_post(
			array(
				'ID'           => $nuova,
				'post_content' => '<!-- wp:page-list {"parentPageID":' . $nuova . '} /-->',
			)
		);
		Archivio::sigilla( $nuova );
		return $nuova;
	}

	// ---- Pubblicazione ----

	/** Pubblica le bozze di questa importazione, poi ripassa i collegamenti. */
	private static function pubblica_passo( array $s ): array {
		$bozze = Archivio::contenuti( $s['id'], false, $s['dopo'], 10, 'draft' );
		foreach ( $bozze as $id ) {
			$intatto = Archivio::intatto( $id );
			$p       = get_post( $id );
			wp_update_post(
				array(
					'ID'            => $id,
					'post_status'   => 'publish',
					'edit_date'     => true,
					'post_date'     => $p->post_date,
					'post_date_gmt' => $p->post_date_gmt,
				)
			);
			if ( $intatto ) {
				Archivio::sigilla( $id );
			}
			$s['dopo'] = $id;
		}
		return $bozze ? $s : self::ricollega( $s );
	}

	// ---- Annullamento ----

	/**
	 * Toglie ciò che è stato copiato, tranne quello che la scuola ha poi modificato. Prima si guarda tutto e poi si
	 * elimina: togliendo una pagina, WordPress sposta quelle che contiene e sembrerebbero modificate.
	 */
	private static function annulla_passo( array $s ): ?array {
		if ( 'guarda' === $s['passo'] ) {
			$contenuti = Archivio::contenuti( $s['id'], false, $s['dopo'], 50 );
			foreach ( $contenuti as $id ) {
				if ( ! Archivio::intatto( $id ) ) {
					self::tieni( $id );
					++$s['tenuti'];
				}
				$s['dopo'] = $id;
			}
			if ( ! $contenuti ) {
				$s['passo'] = 'contenuti';
			}
			return $s;
		}
		$file = 'file' === $s['passo'];
		$gli  = Archivio::contenuti( $s['id'], $file, 0, 5 );
		foreach ( $gli as $id ) {
			if ( ! $file ) {
				$tolto = wp_delete_post( $id, true );
			} else {
				$tolto = self::usato( $id ) ? false : wp_delete_attachment( $id, true );
			}
			if ( ! $tolto ) {
				self::tieni( $id );
			}
		}
		if ( $gli ) {
			return $s;
		}
		if ( ! $file ) {
			$s['passo'] = 'file';
			return $s;
		}
		Archivio::svuota();
		update_option( 'ipvw_esito', $s['tenuti'], false );
		self::ferma_cron();
		return null;
	}

	/** Il contenuto diventa della scuola. Resta solo il vecchio indirizzo, per il rinvio e per non copiarlo due volte. */
	private static function tieni( int $id ): void {
		delete_post_meta( $id, Archivio::IMPORTAZIONE );
		delete_post_meta( $id, Archivio::IMPRONTA );
	}

	/** Un file che compare altrove nel sito non si elimina. */
	private static function usato( int $id ): bool {
		global $wpdb;
		if ( in_array( $id, array( (int) get_option( 'site_icon' ), (int) get_theme_mod( 'custom_logo' ) ), true ) ) {
			return true;
		}
		$dove = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $dove ) {
			return false;
		}
		// I dati degli altri file non contano: "avviso.pdf" non è in uso solo perché esiste "avviso-1.pdf".
		// Senza estensione si trovano anche le copie ridotte, come foto-300x200.jpg.
		$come = '%' . $wpdb->esc_like( preg_replace( '/(-scaled)?\.[^.]+$/', '', $dove ) ) . '%';
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_content LIKE %s AND post_type NOT IN ('revision', 'attachment') LIMIT 1", $come ) )
			|| (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE post_id <> %d AND ( ( meta_key = '_thumbnail_id' AND meta_value = %s ) OR ( meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata') AND meta_value LIKE %s ) ) LIMIT 1", $id, (string) $id, $come ) );
	}
}
