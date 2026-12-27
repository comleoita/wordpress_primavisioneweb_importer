<?php

namespace ImportaPVW\Tests;

use ImportaPVW\Archivio;
use ImportaPVW\Errore;
use ImportaPVW\Importatore;
use ImportaPVW\Pagina;
use ImportaPVW\Rinvii;
use PHPUnit\Framework\TestCase;

/** L'importazione intera, dentro un WordPress di prova. */
class ImportazioneTest extends TestCase {

	private SitoFinto $web;

	protected function setUp(): void {
		foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => array( 'any', 'trash', 'auto-draft', 'inherit' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			'attachment' === get_post_type( $id ) ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true );
		}
		foreach ( array( 'pre_http_request', 'ipvw_ip', 'ipvw_pausa' ) as $f ) {
			remove_all_filters( $f );
		}
		Archivio::svuota();
		delete_option( 'ipvw_esito' );
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( 1 );
		$this->web = new SitoFinto();
		$this->web->accendi();
	}

	private function importa( string $stato = 'draft', array $tipi = array( 'notizia', 'pagina' ), ?string $dal = null ): void {
		$this->cerca();
		$this->copia( $stato, $tipi, $dal );
	}

	private function cerca(): void {
		Importatore::apri( 'www.scuolaprova.example', 1 );
		$this->finoInFondo();
		$this->assertSame( 'pronta', Archivio::stato()['fase'] );
	}

	private function copia( string $stato = 'draft', array $tipi = array( 'notizia', 'pagina' ), ?string $dal = null ): void {
		Importatore::copia_scelti( compact( 'tipi', 'dal', 'stato' ) );
		$this->finoInFondo();
		$this->assertSame( 'finita', Archivio::stato()['fase'] );
	}

	/** Ogni richiesta fa un passo solo: così si prova anche che il lavoro si può interrompere ovunque. */
	private function finoInFondo(): void {
		for ( $i = 0; $i < 500 && Importatore::in_corso( Archivio::stato() ); $i++ ) {
			$this->assertTrue( Importatore::avanza( 0 ) );
		}
		$this->assertFalse( Importatore::in_corso( Archivio::stato() ) );
	}

	private function trova( string $titolo ): ?\WP_Post {
		return get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => array( 'any', 'trash' ), 'title' => $titolo ) )[0] ?? null;
	}

	private function quanti( string $tipo ): int {
		return count( get_posts( array( 'post_type' => $tipo, 'post_status' => array( 'any', 'inherit' ), 'numberposts' => -1 ) ) );
	}

	private function voce( string $percorso ): object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Archivio::tabella() . ' WHERE url = %s', SitoFinto::SITO . $percorso ) );
	}

	public function test_la_ricerca_divide_notizie_e_pagine(): void {
		$this->cerca();
		$n = Archivio::conta();
		$this->assertSame( array( 2, 7 ), array( $n['notizia']['trovata'], $n['pagina']['trovata'] ) );
		// Nel menu: resta una pagina anche se annunciata fra le notizie.
		$this->assertSame( 'pagina', $this->voce( '/pagine/regolamento' )->tipo );
		$this->assertSame( array( '2026-11-20', '2026-11-01' ), array( $this->voce( '/pagine/gita' )->data, $this->voce( '/pagine/avviso' )->data ) );
		// robots.txt esclude queste.
		$this->assertNull( ( fn() => $GLOBALS['wpdb']->get_row( 'SELECT * FROM ' . Archivio::tabella() . " WHERE url LIKE '%nascosta%'" ) )() );
		$this->assertNotContains( SitoFinto::SITO . '/albo-online', $this->web->richieste );
		$this->assertSame( 0, $this->quanti( 'post' ) + $this->quanti( 'page' ) );
	}

	public function test_copia_notizie_pagine_immagini_e_documenti(): void {
		$this->importa();
		$gita = $this->trova( 'Gita al museo' );
		$reg  = $this->trova( 'Regolamento' );
		$this->assertSame( array( 'post', 'draft', '2026-11-20', 'gita', 'closed' ), array( $gita->post_type, $gita->post_status, substr( $gita->post_date, 0, 10 ), $gita->post_name, $gita->comment_status ) );
		$this->assertStringNotContainsString( 'alert', $gita->post_content );
		$this->assertStringNotContainsString( 'onclick', $gita->post_content );

		// La stessa immagine si scarica una volta sola, ha una descrizione ed è in evidenza.
		$foto = get_post_thumbnail_id( $gita->ID );
		$this->assertSame( 'Il museo', get_post_meta( $foto, '_wp_attachment_image_alt', true ) );
		$this->assertCount( 1, array_keys( $this->web->richieste, 'https://img.example/gita.png&rs=1', true ) );
		$this->assertStringContainsString( 'src="' . wp_get_attachment_url( $foto ) . '" alt="Gita al museo" class="wp-image-' . $foto . '"', $gita->post_content );
		$this->assertFileExists( get_attached_file( $foto ) );
		$this->assertFalse( has_post_thumbnail( $reg ) );

		// L'immagine non occupa l'indirizzo della pagina con lo stesso titolo.
		$this->assertStringStartsWith( 'file-', get_post_field( 'post_name', $foto ) );
		$this->assertSame( array( 'gita', 'regolamento' ), array( $gita->post_name, $reg->post_name ) );

		// Collegamenti: fra pagine, a un file citato nel testo.
		$this->assertStringContainsString( 'href="' . home_url( '/?page_id=' . $reg->ID ) . '"', $gita->post_content );
		$this->assertStringContainsString( '/Programma.pdf">programma</a>', $gita->post_content );

		// Lettere accentate, allegati con il loro nome, conteggi e avvisi del vecchio sito tolti.
		$this->assertStringContainsString( 'Novità: è in vigore', $reg->post_content );
		$this->assertStringContainsString( '<h2>Allegati</h2>', $reg->post_content );
		$this->assertStringContainsString( '>Regolamento n.36</a> (PDF, ', $reg->post_content );
		$this->assertStringContainsString( '>Firmato.pdf</a> (P7M, ', $reg->post_content );
		$this->assertStringNotContainsString( 'Contatore', $reg->post_content );
		$this->assertStringNotContainsString( 'revisione', $reg->post_content );
		$this->assertSame( 4, $this->quanti( 'attachment' ) );
	}

	public function test_dice_che_cosa_manca(): void {
		$this->importa();
		$nota = $this->voce( '/pagine/regolamento' )->nota;
		$this->assertStringContainsString( 'video della festa.mp4', $nota );
		$this->assertStringContainsString( 'Manca Modulo.pdf: nel vecchio sito non c\'è più.', $nota );
		$this->assertStringContainsString( 'Manca Finto.pdf: il contenuto non corrisponde', $nota );
		// Il video si riconosce dal nome: non si scarica.
		$this->assertNotContains( SitoFinto::SITO . '/pvw2/app/default/tools.php?act=downloadFile&id=8', $this->web->richieste );
		$this->web->pagine[ SitoFinto::SITO . '/pagine/sparita' ] = SitoFinto::pagina( '', 'Con foto', '<p>Foto <img src="https://img.example/a.png"><img src="https://img.example/b.png&amp;rs=2"></p>' );
		$this->assertSame( 'errore', $this->voce( '/pagine/sparita' )->stato );
		$this->copia();
		$this->assertStringContainsString( "l'immagine a.png: nel vecchio sito non c'è più.\nManca l'immagine b.png:", $this->voce( '/pagine/sparita' )->nota );
		$this->assertSame( 'vuota', $this->voce( '/pagine/vuota' )->stato );
		$this->assertStringContainsString( 'Un collegamento porta ancora al vecchio sito', $this->voce( '/pagine/avviso' )->nota );
		$titoli = array_column( Archivio::da_guardare(), 'titolo' );
		sort( $titoli );
		$this->assertSame( array( 'Avviso', 'Con foto', 'Regolamento', 'Vuota' ), $titoli );
	}

	public function test_ricostruisce_la_gerarchia(): void {
		$this->importa();
		$madre = fn( $t ) => get_the_title( $this->trova( $t )->post_parent );
		// Dalle briciole, dal menu laterale e dalla voce del menu.
		$this->assertSame( array( 'Didattica', 'PTOF', 'Istituto', 'Istituto' ), array( $madre( 'PTOF' ), $madre( 'Allegati del PTOF' ), $madre( 'Contatti' ), $madre( 'Regolamento' ) ) );
		$this->assertSame( 0, $this->trova( 'Didattica' )->post_parent );
		$this->assertSame( 1, count( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'title' => 'Istituto' ) ) ) );
		$this->assertStringContainsString( 'wp:page-list', $this->trova( 'Istituto' )->post_content );
	}

	public function test_ripetere_non_crea_doppioni_e_ritenta_gli_errori(): void {
		$this->importa();
		$prima = array( $this->quanti( 'post' ), $this->quanti( 'page' ), $this->quanti( 'attachment' ) );
		$this->web->pagine[ SitoFinto::SITO . '/pagine/sparita' ] = SitoFinto::pagina( '', 'Ritrovata', '<p>Eccomi.</p>' );
		Importatore::cerca();
		$this->finoInFondo();
		$this->copia();
		// La pagina ritrovata e la sezione "Altre informazioni".
		$this->assertSame( array( $prima[0], $prima[1] + 2, $prima[2] ), array( $this->quanti( 'post' ), $this->quanti( 'page' ), $this->quanti( 'attachment' ) ) );
		$this->assertSame( 'Altre informazioni', get_the_title( $this->trova( 'Ritrovata' )->post_parent ) );

		// Anche dopo aver chiuso e ricominciato da capo.
		Importatore::chiudi();
		$prima = array( $this->quanti( 'post' ), $this->quanti( 'page' ), $this->quanti( 'attachment' ) );
		$this->importa();
		$this->assertSame( $prima, array( $this->quanti( 'post' ), $this->quanti( 'page' ), $this->quanti( 'attachment' ) ) );
		$this->assertStringContainsString( 'C\'era già', $this->voce( '/pagine/gita' )->nota );
	}

	public function test_si_sceglie_che_cosa_copiare(): void {
		$this->importa( 'draft', array( 'notizia', 'pagina' ), '2026-12-01' );
		$this->assertNull( $this->trova( 'Gita al museo' ) );
		$this->assertNotNull( $this->trova( 'PTOF' ) );
		$this->copia( 'draft', array( 'notizia' ) );
		$this->assertNotNull( $this->trova( 'Gita al museo' ) );
		$this->expectException( Errore::class );
		Importatore::copia_scelti( array( 'tipi' => array( 'notizia' ), 'dal' => null, 'stato' => 'draft' ) );
	}

	public function test_pubblicare_conserva_la_data_e_sistema_i_collegamenti(): void {
		$this->importa();
		$gita = $this->trova( 'Gita al museo' );
		$url  = SitoFinto::SITO;
		$this->assertNull( Rinvii::per( '/pagine/gita' ) );
		Importatore::pubblica();
		$this->finoInFondo();
		$gita = get_post( $gita->ID );
		$this->assertSame( array( 'publish', '2026-11-20' ), array( $gita->post_status, substr( $gita->post_date, 0, 10 ) ) );
		$this->assertStringContainsString( 'href="' . home_url( '/istituto/regolamento/' ) . '"', $gita->post_content );
		$this->assertSame( 0, count( wp_get_post_revisions( $gita->ID ) ) );
		$this->assertTrue( Archivio::intatto( $gita->ID ) );

		$this->assertSame( home_url( '/gita/' ), Rinvii::per( '/pagine/gita' ) );
		$this->assertSame( home_url( '/gita/' ), Rinvii::per( '/pagine/gita?fbclid=abc' ) );
		$this->assertSame( home_url( '/istituto/' ), Rinvii::per( '/panoramica/Istituto?source=5' ) );
		$this->assertStringEndsWith( '.pdf', Rinvii::per( '/pvw2/app/default/tools.php?act=viewFile&id=7' ) );
		$this->assertNull( Rinvii::per( '/pvw2/app/default/tools.php?act=viewFile&id=99' ) );
		$this->assertNull( Rinvii::per( '/altro/gita' ) );
		wp_trash_post( $gita->ID );
		$this->assertNull( Rinvii::per( '/pagine/gita' ) );
	}

	public function test_un_rinvio_non_gira_a_vuoto(): void {
		$this->importa( 'publish' );
		$ptof  = $this->trova( 'PTOF' );
		$madre = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pagine' ) );
		wp_update_post( array( 'ID' => $ptof->ID, 'post_parent' => $madre ) );
		$this->assertSame( home_url( '/pagine/ptof/' ), get_permalink( $ptof->ID ) );
		$this->assertNull( Rinvii::per( '/pagine/ptof' ) );
		$this->assertNull( Rinvii::per( '/pagine/ptof/?a=1' ) );
	}

	public function test_annullare_conserva_cio_che_e_stato_modificato(): void {
		$suo = wp_insert_post( array( 'post_title' => 'Della scuola', 'post_status' => 'publish' ) );
		$this->importa();
		$gita = $this->trova( 'Gita al museo' );
		$foto = get_post_thumbnail_id( $gita->ID );
		wp_update_post( array( 'ID' => $gita->ID, 'post_content' => $gita->post_content . '<p>Aggiunto da noi.</p>' ) );
		$pdf = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Regolamento n.36' ) )[0];
		wp_update_post( array( 'ID' => $suo, 'post_content' => '<a href="' . wp_get_attachment_url( $pdf->ID ) . '">Regolamento</a>' ) );
		$firmato = get_attached_file( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Firmato.pdf' ) )[0]->ID );
		$this->assertFileExists( $firmato );

		Importatore::annulla();
		$this->finoInFondo();
		$this->assertNull( Archivio::stato() );
		$this->assertSame( 1, (int) get_option( 'ipvw_esito' ) );
		// Restano la notizia modificata, quella della scuola e i file che usano: foto, programma e regolamento.
		$this->assertSame( array( 2, 0, 3 ), array( $this->quanti( 'post' ), $this->quanti( 'page' ), $this->quanti( 'attachment' ) ) );
		$this->assertFileExists( get_attached_file( $foto ) );
		$this->assertFileDoesNotExist( $firmato );

		// Importando di nuovo, quella conservata non si tocca e non si raddoppia.
		$this->importa();
		$this->assertSame( 1, count( get_posts( array( 'post_status' => 'any', 'title' => 'Gita al museo' ) ) ) );
		$this->assertStringContainsString( 'Aggiunto da noi', get_post( $gita->ID )->post_content );
	}

	public function test_annullare_toglie_tutto_se_nessuno_ha_modificato(): void {
		// Due file con lo stesso nome: il secondo diventa Programma-1.pdf.
		$this->web->pagine[ SitoFinto::SITO . '/pvw2/app/default/tools.php?act=downloadFile&id=20' ] = SitoFinto::file( SitoFinto::pdf( 20 ), 'x.pdf' );
		$this->web->pagine[ SitoFinto::SITO . '/pagine/ptof' ] = SitoFinto::pagina( '', 'PTOF', '<p>x</p>', SitoFinto::allegato( 20, 'Programma.pdf' ) );
		$this->importa( 'publish' );
		Importatore::annulla();
		$this->finoInFondo();
		$this->assertSame( array( 0, 0, 0, 0 ), array( $this->quanti( 'post' ), $this->quanti( 'page' ), $this->quanti( 'attachment' ), (int) get_option( 'ipvw_esito' ) ) );
		$this->assertNull( Rinvii::per( '/pagine/gita' ) );
	}

	public function test_i_contenuti_modificati_non_cambiano_neppure_ripetendo(): void {
		$this->importa();
		$gita = $this->trova( 'Gita al museo' );
		wp_update_post( array( 'ID' => $gita->ID, 'post_content' => '<a href="' . SitoFinto::SITO . '/pagine/regolamento">x</a>' ) );
		$this->web->pagine[ SitoFinto::SITO . '/pagine/sparita' ] = SitoFinto::pagina( '', 'Ritrovata', '<p>Eccomi.</p>' );
		$this->copia();
		$this->assertSame( '<a href="' . SitoFinto::SITO . '/pagine/regolamento">x</a>', get_post( $gita->ID )->post_content );
	}

	public function test_se_il_sito_non_risponde_va_in_pausa_e_riprende_senza_perdere_nulla(): void {
		$this->cerca();
		$pagine = $this->web->pagine;
		Importatore::copia_scelti( array( 'tipi' => array( 'notizia', 'pagina' ), 'dal' => null, 'stato' => 'draft' ) );
		for ( $i = 0; $i < 6; $i++ ) {
			Importatore::avanza( 0 );
		}
		$this->web->pagine = array_map( '__return_false', $pagine );
		$this->finoInFondo();
		$s = Archivio::stato();
		$this->assertTrue( $s['pausa'] );
		$this->assertStringContainsString( 'non risponde', $s['messaggio'] );
		$this->assertArrayNotHasKey( 'errore', Archivio::conta()['pagina'] );

		$this->web->pagine = $pagine;
		Importatore::riprendi();
		$this->finoInFondo();
		$this->assertSame( 'finita', Archivio::stato()['fase'] );
		$this->assertSame( 4, $this->quanti( 'attachment' ) );
		$this->assertSame( array( 1, 1 ), array( Archivio::conta()['pagina']['errore'], Archivio::conta()['pagina']['vuota'] ) );
	}

	public function test_una_sola_pagina_che_non_risponde_non_ferma_le_altre(): void {
		$this->web->pagine[ SitoFinto::SITO . '/pagine/gita' ] = array( 500, '', array() );
		$this->importa();
		$this->assertSame( 'errore', $this->voce( '/pagine/gita' )->stato );
		$this->assertSame( 'collegata', $this->voce( '/pagine/ptof' )->stato );
	}

	public function test_una_pagina_o_un_file_che_interrompe_il_server_si_lascia_indietro(): void {
		global $wpdb;
		$this->cerca();
		Importatore::copia_scelti( array( 'tipi' => array( 'notizia', 'pagina' ), 'dal' => null, 'stato' => 'draft' ) );
		$wpdb->update( Archivio::tabella(), array( 'tentativi' => 3 ), array( 'id' => $this->voce( '/pagine/ptof' )->id ) );
		$reg = $this->voce( '/pagine/regolamento' );
		for ( $i = 0; $i < 50 && ! $reg->lavoro; $i++ ) {
			Importatore::avanza( 0 );
			$reg = $this->voce( '/pagine/regolamento' );
		}
		$lavoro = json_decode( $reg->lavoro, true );
		$lavoro['file'][0]['prove'] = 3;
		Archivio::aggiorna( (int) $reg->id, array( 'lavoro' => $lavoro ) );
		$this->finoInFondo();
		$this->assertStringContainsString( 'interrompe la copia', $this->voce( '/pagine/ptof' )->nota );
		$this->assertStringContainsString( 'Manca Regolamento n.36.pdf: interrompe la copia', $this->voce( '/pagine/regolamento' )->nota );
		$this->assertNotNull( $this->trova( 'Regolamento' ) );
	}

	public function test_se_si_interrompe_dopo_aver_creato_la_pagina_non_la_raddoppia(): void {
		$this->importa();
		$gita = $this->voce( '/pagine/gita' );
		$prima = $this->quanti( 'post' );
		Archivio::aggiorna( (int) $gita->id, array( 'stato' => 'attesa', 'post_id' => 0 ) );
		Archivio::salva_stato( array( 'fase' => 'copia' ) + Archivio::stato() );
		$this->finoInFondo();
		$this->assertSame( $prima, $this->quanti( 'post' ) );
		$this->assertSame( $gita->post_id, $this->voce( '/pagine/gita' )->post_id );
	}

	public function test_si_puo_fermare_e_riprendere(): void {
		Importatore::apri( SitoFinto::SITO, 1 );
		Importatore::ferma();
		$this->assertTrue( Archivio::stato()['pausa'] );
		$this->assertFalse( wp_next_scheduled( 'ipvw_prosegui' ) );
		$n = count( $this->web->richieste );
		Importatore::avanza();
		$this->assertCount( $n, $this->web->richieste );
		Importatore::riprendi();
		$this->assertNotFalse( wp_next_scheduled( 'ipvw_prosegui' ) );
		$this->finoInFondo();
		$this->assertSame( 'pronta', Archivio::stato()['fase'] );
	}

	public function test_un_solo_lavoro_per_volta(): void {
		Importatore::apri( SitoFinto::SITO, 1 );
		foreach ( array( fn() => Importatore::apri( SitoFinto::SITO, 1 ), fn() => Importatore::cerca(), fn() => Importatore::annulla(), fn() => Importatore::chiudi() ) as $f ) {
			try {
				$f();
				$this->fail();
			} catch ( Errore $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
		// Un'altra connessione tiene il blocco: chi arriva dopo non fa nulla.
		$altra = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$altra->query( $altra->prepare( 'SELECT GET_LOCK(%s, 0)', 'ipvw_' . md5( DB_NAME . $GLOBALS['wpdb']->prefix ) ) );
		$n = count( $this->web->richieste );
		$this->assertFalse( Importatore::avanza( 0 ) );
		$this->assertCount( $n, $this->web->richieste );
		$altra->close();
	}

	public function test_rifiuta_i_siti_sbagliati(): void {
		$this->web->pagine['https://altro.example'] = '<p>Un sito qualunque</p>';
		$this->web->pagine['https://interno.example'] = $this->web->pagine[ SitoFinto::SITO ];
		$this->web->ip['interno.example'] = '192.168.1.10';
		$this->web->pagine['https://furbo.example'] = array( 302, '', array( 'location' => 'https://interno.example' ) );
		foreach ( array( '', 'altro.example', 'interno.example', 'furbo.example', 'manca.example' ) as $sito ) {
			try {
				Importatore::apri( $sito, 1 );
				$this->fail( $sito );
			} catch ( Errore $e ) {
				$this->assertNull( Archivio::stato() );
			}
		}
		$this->assertNotContains( 'https://interno.example', $this->web->richieste );
	}

	public function test_con_il_tema_delle_scuole_le_notizie_hanno_tipologia_e_descrizione(): void {
		$finta = ! taxonomy_exists( 'tipologia-articolo' );
		if ( $finta ) {
			register_taxonomy( 'tipologia-articolo', 'post' );
		}
		$this->web->pagine[ SitoFinto::SITO . '/pagine/avviso' ] = SitoFinto::pagina( SitoFinto::notizie(), 'Avviso', '<p>' . str_repeat( 'Perché così è più chiaro. ', 20 ) . '</p>' );
		$this->importa();
		$id    = $this->trova( 'Avviso' )->ID;
		$breve = get_post_meta( $id, '_dsi_articolo_descrizione', true );
		$this->assertSame( array( 'Notizie' ), wp_get_object_terms( $id, 'tipologia-articolo', array( 'fields' => 'names' ) ) );
		$this->assertStringStartsWith( 'Perché così è più chiaro.', $breve );
		$this->assertLessThanOrEqual( 160, mb_strlen( $breve ) );
		$this->assertTrue( Archivio::intatto( $id ) );
		$this->assertSame( '', get_post_meta( $this->trova( 'PTOF' )->ID, '_dsi_articolo_descrizione', true ) );
		if ( $finta ) {
			unregister_taxonomy( 'tipologia-articolo' );
		}
	}

	public function test_la_pagina_si_mostra_in_ogni_fase(): void {
		$vedi = function () {
			ob_start();
			Pagina::mostra();
			return ob_get_clean();
		};
		$this->assertStringContainsString( 'Cerca i contenuti', $vedi() );
		Importatore::apri( SitoFinto::SITO, 1 );
		$this->assertStringContainsString( 'id="ipvw-lavoro"', $vedi() );
		$this->finoInFondo();
		$this->assertStringContainsString( 'Ho trovato 2 notizie e 7 pagine', $vedi() );
		$this->web->pagine[ SitoFinto::SITO . '/pagine/regolamento' ] = SitoFinto::pagina( '', 'Il &lt;script&gt;alert(1)&lt;/script&gt;', '<p>x</p>', SitoFinto::allegato( 99, '&lt;img src=x onerror=alert(1)&gt;.pdf' ) );
		$this->copia();
		$h = $vedi();
		$this->assertStringContainsString( 'Fatto: ho copiato 2 notizie e 5 pagine', $h );
		$this->assertStringContainsString( 'Pubblica le 8 bozze', $h );
		$this->assertStringContainsString( 'Da controllare', $h );
		// Ciò che arriva dal vecchio sito si mostra sempre come testo.
		$this->assertStringNotContainsString( '<script>alert', $h );
		$this->assertStringNotContainsString( '<img src=x', $h );
		wp_set_current_user( 0 );
		$this->assertSame( '', $vedi() );
	}
}
