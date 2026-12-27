<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/** La pagina in Strumenti. Mostra una cosa per volta: indirizzo, ricerca, scelta, avanzamento, risultato. */
class Pagina {

	private const NOME     = 'importa-prima-visione-web';
	private const PERMESSO = 'manage_options';

	private const AZIONI = array( 'apri', 'cerca', 'copia', 'ferma', 'riprendi', 'pubblica', 'annulla', 'chiudi' );

	public static function registra(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'risorse' ) );
		add_action( 'admin_post_ipvw', array( self::class, 'azione' ) );
		add_action( 'wp_ajax_ipvw_avanza', array( self::class, 'avanza' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FILE ), array( self::class, 'collegamenti' ) );
	}

	public static function indirizzo(): string {
		return admin_url( 'tools.php?page=' . self::NOME );
	}

	public static function menu(): void {
		add_management_page( 'Importa da Prima Visione Web', 'Prima Visione Web', self::PERMESSO, self::NOME, array( self::class, 'mostra' ) );
	}

	public static function collegamenti( array $c ): array {
		return array_merge( array( '<a href="' . esc_url( self::indirizzo() ) . '">Importa</a>' ), $c );
	}

	public static function risorse( string $dove ): void {
		if ( 'tools_page_' . self::NOME !== $dove ) {
			return;
		}
		wp_enqueue_style( 'ipvw', plugins_url( 'assets/admin.css', FILE ), array(), VERSIONE );
		wp_enqueue_script( 'ipvw', plugins_url( 'assets/admin.js', FILE ), array(), VERSIONE, true );
		wp_localize_script(
			'ipvw',
			'ipvw',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ipvw_avanza' ),
			)
		);
	}

	// ---- Richieste ----

	/** Tutti i pulsanti arrivano qui. */
	public static function azione(): void {
		if ( ! current_user_can( self::PERMESSO ) ) {
			wp_die( 'Non hai il permesso di importare contenuti.', 403 );
		}
		check_admin_referer( 'ipvw' );
		$fai = sanitize_key( wp_unslash( $_POST['fai'] ?? '' ) );
		if ( ! in_array( $fai, self::AZIONI, true ) ) {
			wp_die( 'Richiesta non valida.', 400 );
		}
		try {
			self::esegui( $fai );
		} catch ( Errore $e ) {
			set_transient( 'ipvw_errore_' . get_current_user_id(), $e->getMessage(), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::indirizzo() );
		exit;
	}

	/** @throws Errore Se la richiesta non si può eseguire. */
	private static function esegui( string $fai ): void {
		// Il nonce è già stato controllato in azione().
		// phpcs:disable WordPress.Security.NonceVerification
		switch ( $fai ) {
			case 'apri':
				$url = sanitize_text_field( wp_unslash( $_POST['indirizzo'] ?? '' ) );
				if ( empty( $_POST['titolare'] ) ) {
					throw new Errore( 'Per continuare conferma che il sito e i suoi contenuti sono della scuola.' );
				}
				Importatore::apri( $url, get_current_user_id() );
				break;
			case 'copia':
				$tipi  = array_values( array_intersect( array( 'notizia', 'pagina' ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['tipi'] ?? array() ) ) ) );
				$dal   = sanitize_text_field( wp_unslash( $_POST['dal'] ?? '' ) );
				$stato = 'publish' === sanitize_key( wp_unslash( $_POST['stato'] ?? '' ) ) ? 'publish' : 'draft';
				if ( ! $tipi ) {
					throw new Errore( 'Scegli almeno una cosa da copiare.' );
				}
				if ( '' !== $dal && ! Lettore::data( $dal ) ) {
					throw new Errore( 'La data non è valida.' );
				}
				Importatore::copia_scelti(
					array(
						'tipi'  => $tipi,
						'dal'   => '' !== $dal ? Lettore::data( $dal ) : null,
						'stato' => $stato,
					)
				);
				break;
			case 'annulla':
				if ( empty( $_POST['certo'] ) ) {
					throw new Errore( 'Per annullare spunta la casella di conferma.' );
				}
				Importatore::annulla();
				break;
			default:
				Importatore::$fai();
		}
		// phpcs:enable
	}

	/** Chiamata di continuo dalla pagina aperta: fa un po' di lavoro e dice a che punto siamo. */
	public static function avanza(): void {
		check_ajax_referer( 'ipvw_avanza' );
		if ( ! current_user_can( self::PERMESSO ) ) {
			wp_send_json_error( null, 403 );
		}
		Importatore::avanza();
		$s = Archivio::stato();
		wp_send_json_success( array( 'inCorso' => Importatore::in_corso( $s ) ) + ( $s ? self::punto( $s ) : array() ) );
	}

	/** @return array{testo: string, percento: ?int, dettaglio: string} */
	private static function punto( array $s ): array {
		$conta = Archivio::conta();
		$in    = fn( string ...$stati ) => array_sum( array_map( fn( $t ) => array_sum( array_intersect_key( $t, array_flip( $stati ) ) ), $conta ) );
		$tot   = max( 1, (int) $s['totale'] );
		switch ( $s['fase'] ) {
			case 'ricerca':
				$c = $s['cursore'];
				return array(
					'testo'     => 'Cerco notizie e pagine nel vecchio sito…',
					'percento'  => $c ? (int) ( 100 - 90 * count( $c['mesi'] ) / max( 1, $c['quanti'] ) ) : 2,
					'dettaglio' => self::quante( array_sum( $conta['notizia'] ), array_sum( $conta['pagina'] ) ) . ' finora',
				);
			case 'copia':
				$v     = Archivio::prossima( 'attesa' );
				$resta = $in( 'attesa' );
				$file  = $v && $v['lavoro'] ? count( $v['lavoro']['file'] ) : 0;
				$fatti = $file ? count( array_filter( $v['lavoro']['file'], fn( $f ) => isset( $f['id'] ) || isset( $f['nota'] ) ) ) : 0;
				$parte = $file ? $fatti / $file : 0;
				return array(
					'testo'     => 'Copio i contenuti: ' . ( $tot - $resta ) . " di $tot",
					'percento'  => (int) min( 95, 95 * ( $tot - $resta + $parte ) / $tot ),
					'dettaglio' => $v ? $v['titolo'] . ( $file > 1 ? " (file $fatti di $file)" : '' ) : '',
				);
			case 'annulla':
				$resta = Archivio::quanti( $s['id'], false ) + Archivio::quanti( $s['id'], true );
				return array(
					'testo'     => 'Tolgo ciò che era stato copiato…',
					'percento'  => (int) min( 99, 100 * ( $tot - $resta ) / $tot ),
					'dettaglio' => '',
				);
			default:
				return array(
					'testo'     => 'pubblica' === $s['fase'] ? 'Pubblico le bozze…' : 'Sistemo i collegamenti fra le pagine…',
					'percento'  => 'pubblica' === $s['fase'] ? null : 97,
					'dettaglio' => '',
				);
		}
	}

	private static function quante( int $notizie, int $pagine ): string {
		$parti = array();
		if ( $notizie || ! $pagine ) {
			$parti[] = number_format_i18n( $notizie ) . ( 1 === $notizie ? ' notizia' : ' notizie' );
		}
		if ( $pagine ) {
			$parti[] = number_format_i18n( $pagine ) . ( 1 === $pagine ? ' pagina' : ' pagine' );
		}
		return implode( ' e ', $parti );
	}

	// ---- Schermate ----

	public static function mostra(): void {
		if ( ! current_user_can( self::PERMESSO ) ) {
			return;
		}
		Archivio::prepara();
		$s = Archivio::stato();
		echo '<div class="wrap ipvw"><h1>Importa da Prima Visione Web</h1>';
		self::avvisi();
		if ( ! $s ) {
			self::inizio();
		} else {
			$host = (string) wp_parse_url( $s['indirizzo'], PHP_URL_HOST );
			echo '<p class="ipvw-sito">Vecchio sito: <a href="' . esc_url( $s['indirizzo'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $host ) . '</a></p>';
			if ( Importatore::in_corso( $s ) ) {
				self::lavoro( $s );
			} elseif ( $s['pausa'] ) {
				self::pausa( $s );
			} else {
				self::scelta( $s );
			}
		}
		echo '</div>';
	}

	private static function avvisi(): void {
		$chi    = 'ipvw_errore_' . get_current_user_id();
		$errore = get_transient( $chi );
		if ( $errore ) {
			delete_transient( $chi );
			echo '<div class="notice notice-error"><p>' . esc_html( $errore ) . '</p></div>';
		}
		$tenuti = get_option( 'ipvw_esito' );
		if ( false !== $tenuti ) {
			delete_option( 'ipvw_esito' );
			$tenuti = (int) $tenuti;
			$testo  = 'L\'importazione è stata annullata.';
			if ( $tenuti ) {
				$testo .= 1 === $tenuti ? ' Un contenuto è rimasto perché è stato modificato dopo la copia.' : " $tenuti contenuti sono rimasti perché sono stati modificati dopo la copia.";
			}
			echo '<div class="notice notice-success"><p>' . esc_html( $testo ) . '</p></div>';
		}
	}

	private static function modulo( string $fai, string $classe = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $classe ) . '">';
		echo '<input type="hidden" name="action" value="ipvw"><input type="hidden" name="fai" value="' . esc_attr( $fai ) . '">';
		wp_nonce_field( 'ipvw', '_wpnonce', false );
	}

	private static function pulsante( string $fai, string $testo, string $tipo = 'secondary' ): void {
		self::modulo( $fai, 'ipvw-riga' );
		echo '<button class="button button-' . esc_attr( $tipo ) . '">' . esc_html( $testo ) . '</button></form>';
	}

	private static function inizio(): void {
		?>
		<div class="card">
			<h2>Il vecchio sito</h2>
			<p>Il plugin legge le pagine pubbliche del vecchio sito e le ricrea qui, con immagini e documenti. Il vecchio sito non viene modificato.</p>
			<?php self::modulo( 'apri' ); ?>
				<p>
					<label for="ipvw-indirizzo"><strong>Indirizzo</strong></label>
					<input type="text" inputmode="url" id="ipvw-indirizzo" name="indirizzo" class="large-text" placeholder="www.nomescuola.edu.it" required autocomplete="url">
				</p>
				<p><label><input type="checkbox" name="titolare" value="1" required> Il sito e i suoi contenuti sono della scuola, che mi ha incaricato di trasferirli.</label></p>
				<p><button class="button button-primary button-hero">Cerca i contenuti</button></p>
				<p class="description">Prima vedrai che cosa c'è: non si copia nulla finché non lo decidi tu.</p>
			</form>
		</div>
		<p class="description">Versione beta, senza garanzie: prima di cominciare fai una copia di sicurezza di WordPress.</p>
		<?php
	}

	private static function lavoro( array $s ): void {
		$p = self::punto( $s );
		?>
		<div class="card" id="ipvw-lavoro">
			<h2 id="ipvw-testo" aria-live="polite"><?php echo esc_html( $p['testo'] ); ?></h2>
			<progress id="ipvw-barra" max="100" aria-labelledby="ipvw-testo"<?php echo null === $p['percento'] ? '' : ' value="' . (int) $p['percento'] . '"'; ?>></progress>
			<p id="ipvw-dettaglio" class="ipvw-dettaglio"><?php echo esc_html( $p['dettaglio'] ); ?></p>
			<p>Lascia aperta questa pagina per andare più veloce. Se la chiudi il lavoro prosegue piano con le visite al sito, e riprende quando torni.</p>
			<noscript><p>Nel browser JavaScript è spento: ricarica ogni tanto la pagina per vedere a che punto siamo.</p></noscript>
			<?php
			if ( 'annulla' !== $s['fase'] ) {
				self::pulsante( 'ferma', 'Ferma' );
			}
			?>
		</div>
		<?php
	}

	private static function pausa( array $s ): void {
		$p = self::punto( $s );
		?>
		<div class="card">
			<h2>In pausa</h2>
			<p><?php echo esc_html( $s['messaggio'] ); ?></p>
			<?php if ( null !== $p['percento'] ) : ?>
				<progress max="100" value="<?php echo (int) $p['percento']; ?>" aria-label="Avanzamento"></progress>
			<?php endif; ?>
			<p class="ipvw-dettaglio"><?php echo esc_html( $p['testo'] ); ?></p>
			<?php self::pulsante( 'riprendi', 'Riprendi', 'primary' ); ?>
		</div>
		<?php
		self::fine( $s, false );
	}

	private static function scelta( array $s ): void {
		$conta  = Archivio::conta();
		$resta  = array_map( fn( $t ) => ( $t['trovata'] ?? 0 ) + ( $t['errore'] ?? 0 ), $conta );
		$fatti  = array_map( fn( $t ) => ( $t['copiata'] ?? 0 ) + ( $t['collegata'] ?? 0 ), $conta );
		$finita = array_sum( $fatti ) > 0;
		if ( $finita ) {
			self::risultato( $s, $fatti );
		}
		if ( array_sum( $resta ) ) {
			if ( $finita ) {
				echo '<details class="card ipvw-altro"><summary>Copia il resto: ' . esc_html( self::quante( $resta['notizia'], $resta['pagina'] ) ) . '</summary>';
			} else {
				echo '<div class="card"><h2>Ho trovato ' . esc_html( self::quante( $resta['notizia'], $resta['pagina'] ) ) . '</h2>';
			}
			self::modulo( 'copia' );
			?>
				<fieldset>
					<legend>Che cosa copio?</legend>
					<?php
					foreach ( array( 'notizia' => 'Notizie: diventano articoli', 'pagina' => 'Pagine: restano pagine, nello stesso ordine' ) as $tipo => $nome ) {
						if ( $resta[ $tipo ] ) {
							echo '<label><input type="checkbox" name="tipi[]" value="' . esc_attr( $tipo ) . '" checked> ' . esc_html( "$nome (" . number_format_i18n( $resta[ $tipo ] ) . ')' ) . '</label>';
						}
					}
					?>
				</fieldset>
				<?php if ( $resta['notizia'] ) : ?>
					<p>
						<label for="ipvw-dal">Solo le notizie dal</label>
						<input type="date" id="ipvw-dal" name="dal" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
						<span class="description">Vuoto: tutte. Le pagine si copiano sempre.</span>
					</p>
				<?php endif; ?>
				<fieldset>
					<legend>Come le salvo?</legend>
					<label><input type="radio" name="stato" value="draft" checked> In bozza: le controlli e poi le pubblichi, anche tutte insieme</label>
					<label><input type="radio" name="stato" value="publish"> Già pubblicate</label>
				</fieldset>
				<?php if ( Tema::scuole() ) : ?>
					<p class="description">È attivo il tema Design Scuole Italia: le notizie avranno la tipologia «Notizie» e la descrizione breve.</p>
				<?php endif; ?>
				<p><button class="button button-primary button-hero">Copia</button></p>
			</form>
			<?php
			echo $finita ? '</details>' : '</div>';
		} elseif ( ! $finita ) {
			echo '<div class="card"><h2>Non c\'è niente da copiare</h2><p>Nel vecchio sito non ho trovato altri contenuti.</p></div>';
		}
		self::mancanti();
		self::fine( $s, true );
	}

	private static function risultato( array $s, array $fatti ): void {
		$bozze = Archivio::quanti( $s['id'], false, 'draft' );
		?>
		<div class="card ipvw-fatto">
			<h2>Fatto: ho copiato <?php echo esc_html( self::quante( $fatti['notizia'], $fatti['pagina'] ) ); ?></h2>
			<p><?php echo esc_html( number_format_i18n( Archivio::quanti( $s['id'], true ) ) ); ?> file sono nella libreria dei media.</p>
			<?php if ( $bozze ) : ?>
				<p>Dai un'occhiata alle bozze, poi pubblicale una per una o tutte insieme.</p>
			<?php elseif ( ! get_option( 'permalink_structure' ) ) : ?>
				<p><strong>Per far funzionare i vecchi indirizzi</strong> scegli una struttura leggibile in <a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>">Impostazioni → Permalink</a>.</p>
			<?php else : ?>
				<p>Quando questo WordPress prenderà il posto del vecchio sito, chi usa un vecchio indirizzo arriverà da solo alla pagina nuova.</p>
			<?php endif; ?>
			<div class="ipvw-azioni">
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">Vedi gli articoli</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>">Vedi le pagine</a>
				<?php
				if ( $bozze ) {
					self::pulsante( 'pubblica', 1 === $bozze ? 'Pubblica la bozza' : "Pubblica le $bozze bozze", 'primary' );
				}
				?>
			</div>
		</div>
		<?php
	}

	private static function mancanti(): void {
		$voci = Archivio::da_guardare();
		if ( ! $voci ) {
			return;
		}
		$nomi = array(
			'errore' => 'Non copiata',
			'vuota'  => 'Vuota',
		);
		?>
		<h2>Da controllare (<?php echo esc_html( number_format_i18n( count( $voci ) ) ); ?>)</h2>
		<p>Qui c'è tutto quello che non è stato copiato, o che va guardato a mano.</p>
		<table class="widefat striped ipvw-mancanti">
			<thead><tr><th scope="col">Contenuto</th><th scope="col">Che cosa manca</th><th scope="col">Vai</th></tr></thead>
			<tbody>
			<?php foreach ( $voci as $v ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $v->titolo ); ?></strong><?php echo isset( $nomi[ $v->stato ] ) ? ' <span class="ipvw-segno">' . esc_html( $nomi[ $v->stato ] ) . '</span>' : ''; ?></td>
					<td><?php echo wp_kses( nl2br( esc_html( $v->nota ) ), array( 'br' => array() ) ); ?></td>
					<td>
						<a href="<?php echo esc_url( $v->url ); ?>" target="_blank" rel="noopener noreferrer">Vecchia pagina</a>
						<?php
						$modifica = $v->post_id ? get_edit_post_link( (int) $v->post_id ) : null;
						if ( $modifica ) {
							echo '<br><a href="' . esc_url( $modifica ) . '">Modifica la nuova</a>';
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function fine( array $s, bool $ferma ): void {
		$copiati = Archivio::quanti( $s['id'], false ) + Archivio::quanti( $s['id'], true );
		?>
		<details class="card ipvw-altro">
			<summary>Altre operazioni</summary>
			<?php if ( $ferma ) : ?>
				<h3>Cerca di nuovo</h3>
				<p>Aggiunge ciò che nel frattempo è comparso nel vecchio sito. Quello già copiato non si tocca.</p>
				<?php
				self::pulsante( 'cerca', 'Cerca di nuovo' );
			endif;
			if ( $ferma && $copiati ) :
				?>
				<h3>Chiudi l'importazione</h3>
				<p>Tiene tutto ciò che è stato copiato e i rinvii dai vecchi indirizzi; dimentica questo elenco. Dopo non si potrà più annullare.</p>
				<?php
				self::pulsante( 'chiudi', 'Chiudi' );
			endif;
			?>
			<h3>Annulla l'importazione</h3>
			<?php
			self::modulo( 'annulla' );
			if ( $copiati ) :
				?>
				<p>Elimina per sempre i contenuti e i file copiati. Restano quelli che hai modificato o pubblicato a mano, con i loro file.</p>
				<p><label><input type="checkbox" name="certo" value="1" required> Ho capito, elimina ciò che è stato copiato</label></p>
			<?php else : ?>
				<p>Non è stato copiato ancora nulla: si torna all'inizio.</p>
				<input type="hidden" name="certo" value="1">
			<?php endif; ?>
			<p><button class="button ipvw-elimina">Annulla l'importazione</button></p>
			</form>
		</details>
		<?php
	}
}
