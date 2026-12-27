<?php

namespace ImportaPVW\Tests;

use ImportaPVW\Errore;
use ImportaPVW\Html;
use ImportaPVW\Lettore;
use ImportaPVW\Media;
use ImportaPVW\Rete;
use PHPUnit\Framework\TestCase;

/** Le parti che leggono, senza salvare nulla. */
class LetturaTest extends TestCase {

	private const S = SitoFinto::SITO;

	public function test_riconosce_il_sito_dai_segni_e_non_dalle_parole(): void {
		$this->assertTrue( Lettore::riconosce( '<meta name="pvw-sede_codice" content="A">' ) );
		$this->assertTrue( Lettore::riconosce( '<link href="/pvw2/css/a.css">' ) );
		$this->assertFalse( Lettore::riconosce( '<p>Un tempo usavamo Prima Visione Web</p>' ) );
	}

	public function test_robots_vale_la_regola_piu_lunga(): void {
		$r = Lettore::robots( "User-agent: altro\nDisallow: /pagine/\n\nUser-agent: *\nAllow: /$\nAllow: /pagine/ # tutte\nDisallow: /pagine/*/privata\nDisallow: /albo-online\nDisallow: /" );
		foreach ( array( '/' => true, '/pagine/x' => true, '/pagine/x/privata' => false, '/albo-online' => false, '/altro' => false ) as $p => $si ) {
			$this->assertSame( $si, Lettore::ammesso( $r, $p ), $p );
		}
		$this->assertTrue( Lettore::ammesso( array(), '/qualunque' ) );
	}

	public function test_corregge_solo_le_lettere_in_windows_1252(): void {
		$this->assertSame( 'Città perché “bene” €', Html::utf8( "Citt\xE0 perché \x93bene\x94 \x80" ) );
		$this->assertSame( 'già a posto', Html::utf8( "\xEF\xBB\xBFgià a posto" ) );
	}

	public function test_gli_indirizzi_uguali_hanno_la_stessa_chiave(): void {
		$c = fn( $u ) => Lettore::chiave( $u, self::S );
		$this->assertSame( $c( self::S . '/pagine/gita' ), $c( 'http://scuolaprova.example/pagine/Gita/?source=5#a' ) );
		$this->assertSame( $c( self::S . '/pvw2/app/default/tools.php?act=viewFile&id=7' ), $c( self::S . '/pvw2/app/default/tools.php?act=downloadFile&id=7' ) );
		$this->assertNotSame( $c( self::S . '/pvw2/app/default/tools.php?act=viewFile&id=7' ), $c( self::S . '/pvw2/app/default/tools.php?act=viewFile&id=8' ) );
		$this->assertNotSame( $c( self::S . '/pagine/gita' ), $c( 'https://altro.example/pagine/gita' ) );
	}

	public function test_i_documenti_di_altri_siti_restano_dove_sono(): void {
		$this->assertTrue( Lettore::e_file( self::S . '/pvw2/app/default/tools.php?act=viewFile&id=7', self::S ) );
		$this->assertTrue( Lettore::e_file( self::S . '/testo/a.PDF', self::S ) );
		$this->assertTrue( Lettore::e_file( 'https://web.spaggiari.eu/x/a.pdf', self::S ) );
		$this->assertFalse( Lettore::e_file( 'https://www.ministero.example/a.pdf', self::S ) );
		$this->assertFalse( Lettore::e_file( 'https://nonspaggiari.eu/a.pdf', self::S ) );
		$this->assertFalse( Lettore::e_file( self::S . '/pagine/a', self::S ) );
	}

	public function test_semplifica_il_testo(): void {
		$f = fn( $h ) => Html::semplifica( $h, self::S . '/pagine/x' );
		$this->assertSame( '<p>Uno</p>' . "\n\n" . '<p>due <strong>tre</strong></p>', $f( '<div class="a"><div style="x">Uno</div><span>due <strong onclick="y">tre</strong></span></div>' ) );
		$this->assertSame( '<h2>Titolo</h2>', $f( '<h1 class="b"><font>Titolo</font></h1><p>&nbsp;</p><script>x</script><!-- c -->' ) );
		$this->assertSame( '<p><a href="' . self::S . '/pagine/y">qui</a> e <a href="mailto:a@b.example">scrivi</a> no</p>', $f( '<p><a target="_blank" href="/pagine/y">qui</a> e <a href="mailto:a@b.example">scrivi</a> <a href="javascript:alert(1)">no</a></p>' ) );
		$this->assertSame( '<p><a href="https://www.youtube.com/watch?v=abcdef12345">Guarda il video</a></p>', $f( '<iframe src="//www.youtube.com/embed/abcdef12345?rel=0"></iframe>' ) );
		$this->assertStringContainsString( '<td colspan="2">Cella</td>', $f( '<table border="1"><tr><td colspan="2" width="5"><div>Cella</div></td></tr></table>' ) );
		$this->assertSame( '<p><img src="https://img.example/a.png&amp;rs=1" alt=""></p>', $f( '<img src="https://img.example/a.png&amp;rs=1 " onerror="alert(1)"><img src="/pvw2/img/icona.png">' ) );
		$this->assertSame( '<p>Perché è così</p>', $f( 'Perché è&nbsp;così' ) );
		$this->assertSame( '', $f( '' ) );
	}

	public function test_le_estensioni_si_riconoscono_dal_nome(): void {
		$this->assertSame( '', Media::estensione( 'Circolare n.36' ) );
		$this->assertSame( 'pdf', Media::estensione( 'Circolare n.36.PDF ' ) );
		$this->assertSame( 'p7m', Media::estensione( 'atto.pdf.p7m' ) );
		$this->assertSame( 'mp4', Media::estensione( 'festa.mp4' ) );
	}

	public function test_una_notizia_ha_il_giorno_solo_se_e_sicuro(): void {
		$this->assertSame( '2026-11-20', Lettore::data_notizia( '2026-11', '2026-11-20' ) );
		$this->assertSame( '2026-11-01', Lettore::data_notizia( '2026-11', '2026-12-05' ) );
		$this->assertSame( '2026-11-01', Lettore::data_notizia( '2026-11', null ) );
	}

	public function test_non_si_raggiunge_la_rete_interna(): void {
		foreach ( array( '10.0.0.1', '127.0.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1' ) as $ip ) {
			$this->assertFalse( Rete::pubblico( $ip ), $ip );
		}
		$this->assertTrue( Rete::pubblico( '93.184.216.34' ) );
		foreach ( array( 'http://127.0.0.1/', 'http://192.168.1.1/x', 'ftp://scuola.example/', 'http://utente:pw@scuola.example/', 'http://scuola.example:8080/', 'http://[::1]/' ) as $url ) {
			try {
				Rete::prendi( $url );
				$this->fail( $url );
			} catch ( Errore $e ) {
				$this->assertFalse( $e->passeggero(), $url );
			}
		}
	}
}
