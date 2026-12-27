<?php

namespace ImportaPVW\Tests;

/** Un vecchio sito inventato: risponde al posto della rete e ricorda che cosa gli è stato chiesto. */
class SitoFinto {

	public const SITO = 'https://www.scuolaprova.example';

	/** @var array<string, array{int, string, array<string, string>}|string|false> indirizzo => risposta; false = non risponde */
	public array $pagine = array();

	/** @var list<string> */
	public array $richieste = array();

	/** @var array<string, string> */
	public array $ip = array();

	public function __construct() {
		$menu  = '<ul data-element="menu">'
			. '<li><a href="#"><span>Istituto</span></a><ul><li class="d-none"><a href="/panoramica/Istituto">Panoramica</a></li><li><a href="/pagine/regolamento">Regolamento</a></li><li><a href="/pagine/contatti?source=2">Contatti</a></li></ul></li>'
			. '<li><a href="/pagine/didattica">Didattica</a></li></ul>';
		$mesi  = fn( $a, $n ) => '<main id="maincontent"><div class="menu-laterale"><a href="/' . $a . '?date=2026-11">Novembre <span class="badge">' . $n . '</span></a><a href="/' . $a . '?date=2026-12">Dicembre </a></div></main>';
		$riga  = fn( $p, $t, $img ) => '<div class="media">' . $img . '<div class="media-body"><a href="/pagine/' . $p . '"><h2>' . $t . '</h2></a></div></div>';
		$vuota = '<img src="/pvw2/img/placeholder-news.png" alt="">';
		$s     = self::SITO;
		$home  = '<html><head><meta name="pvw-sede_codice" content="XX000"></head><body>' . $menu . '</body></html>';
		$mappa = array( 'pagine/gita', 'pagine/avviso', 'pagine/regolamento', 'pagine/contatti', 'pagine/didattica', 'pagine/ptof', 'pagine/allegati-ptof', 'pagine/vuota', 'pagine/sparita', 'pagine/nascosta', 'albo-online' );
		$this->pagine = array(
			$s                             => $home,
			"$s/"                          => $home,
			"$s/robots.txt"                => "User-agent: *\nAllow: /$\nAllow: /archivio-news\nAllow: /archivio-info\nAllow: /pagine/\nDisallow: /pagine/nascosta\nDisallow: /albo-online\nAllow: /sitemap.xml\nDisallow: /\n",
			"$s/sitemap.xml"               => '<?xml version="1.0"?><urlset>' . implode( '', array_map( fn( $p ) => "<url><loc>$s/$p</loc><lastmod>" . ( 'pagine/avviso' === $p ? '2026-12-05' : '2026-11-20' ) . '</lastmod></url>', $mappa ) ) . '</urlset>',
			"$s/archivio-news"             => $mesi( 'archivio-news', 3 ),
			"$s/archivio-info"             => $mesi( 'archivio-info', 2 ),
			"$s/archivio-news?date=2026-11" => '<main id="maincontent">' . $riga( 'gita', 'Gita al museo', '<img src="https://img.example/gita.png&amp;rs=1" alt="Il museo">' ) . $riga( 'avviso', 'Avviso', $vuota ) . $riga( 'regolamento', 'Regolamento', $vuota ) . '</main>',
			"$s/archivio-info?date=2026-11" => '<main id="maincontent">' . $riga( 'ptof', 'PTOF', $vuota ) . $riga( 'allegati-ptof', 'Allegati del PTOF', $vuota ) . '</main>',
			"$s/pagine/gita"               => self::pagina( self::notizie(), 'Gita al museo', '<p>Si parte alle 8. Vedi il <a href="/pagine/regolamento">regolamento</a> e il <a href="' . $s . '/pvw2/app/default/tools.php?act=viewFile&amp;id=9">programma</a>.</p><p><img src="https://img.example/gita.png&amp;rs=1 "></p><script>alert(1)</script><p onclick="x()">Ciao</p>' ),
			"$s/pagine/avviso"             => self::pagina( self::notizie(), 'Avviso', '<div>Domani si entra alle 9. <a href="/pagine/mai-esistita">Dettagli</a></div>' ),
			// Dichiara UTF-8 ma è scritta in Windows-1252.
			"$s/pagine/regolamento"        => mb_convert_encoding( self::pagina( self::notizie(), 'Regolamento', '<p>Novità: è in vigore.</p>', self::allegato( 7, 'Regolamento n.36.pdf' ) . self::allegato( 8, 'video della festa.mp4' ) . self::allegato( 10, 'Modulo.pdf' ) . self::allegato( 11, 'Finto.pdf' ) . self::allegato( 12, 'Firmato.pdf.p7m' ) ), 'Windows-1252', 'UTF-8' ),
			"$s/pagine/contatti"           => self::pagina( self::briciola( '/panoramica/Istituto?source=5', 'Istituto' ), 'Contatti', '<p>Telefono: <a href="tel:+390300000">030 0000</a></p>' ),
			"$s/pagine/didattica"          => self::pagina( '', 'Didattica', '<p>La nostra didattica.</p>' ),
			"$s/pagine/ptof"               => self::pagina( self::briciola( '/pagine/didattica', 'Didattica' ), 'PTOF', '<p>Il piano triennale.</p>' ),
			"$s/pagine/allegati-ptof"      => self::pagina( self::notizie(), 'Allegati del PTOF', '<p>Elenco.</p>', '', '<div class="menu-laterale"><ul><li class="base-parent"><div class="titolo"><a href="/pagine/ptof">PTOF</a></div></li></ul></div>' ),
			"$s/pagine/vuota"              => self::pagina( '', 'Vuota', '<p>&nbsp;</p>' ),
			'https://img.example/gita.png&rs=1' => self::file( self::png(), 'gita.png' ),
			"$s/pvw2/app/default/tools.php?act=downloadFile&id=7" => array( 302, '', array( 'location' => 'https://file.example/scarica/7' ) ),
			'https://file.example/scarica/7' => self::file( self::pdf(), 'reg.pdf' ),
			"$s/pvw2/app/default/tools.php?act=viewFile&id=9" => self::file( self::pdf( 9 ), 'Programma.pdf' ),
			"$s/pvw2/app/default/tools.php?act=downloadFile&id=11" => self::file( '<html><body>Errore del server</body></html>', 'Finto.pdf' ),
			"$s/pvw2/app/default/tools.php?act=downloadFile&id=12" => self::file( "\x30\x82\x01\x0a\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02" . str_repeat( "\xa0\x00\x82", 60 ), 'x.p7m' ),
		);
	}

	public function accendi(): void {
		add_filter( 'pre_http_request', array( $this, 'rispondi' ), 10, 3 );
		add_filter( 'ipvw_ip', fn( $ip, $host ) => array( $this->ip[ $host ] ?? '93.184.216.34' ), 10, 2 );
		add_filter( 'ipvw_pausa', '__return_zero' );
	}

	/** @internal */
	public function rispondi( $prima, array $args, string $url ) {
		$this->richieste[] = $url;
		$r                 = $this->pagine[ $url ] ?? array( 404, 'Non trovata', array() );
		if ( false === $r ) {
			return new \WP_Error( 'http_request_failed', 'timeout' );
		}
		$r = is_string( $r ) ? array( 200, $r, array() ) : $r;
		if ( $args['stream'] ) {
			file_put_contents( $args['filename'], $r[1] );
		}
		return array(
			'headers'  => $r[2],
			'body'     => $args['stream'] ? '' : $r[1],
			'response' => array(
				'code'    => $r[0],
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => $args['filename'],
		);
	}

	public static function pagina( string $briciole, string $titolo, string $testo, string $allegati = '', string $lato = '' ): string {
		return '<html><body><main id="maincontent"><ol class="breadcrumb flex-wrap"><li class="breadcrumb-item"><a href="/">Home</a></li>' . $briciole . '<li class="breadcrumb-item">' . $titolo . '</li></ol><section class="contenuto-sito">' . $lato
			. '<div class="pagina col-12"><div class="row"><h1>' . $titolo . '</h1></div><div class="row"><div class="col-12">' . $testo . '</div></div>' . ( $allegati ? '<h6>Allegati</h6>' . $allegati : '' )
			. '<p><a class="d-none" data-element="topic-list">Notizie</a></p><p data-element="metadata">Ultima revisione il 20-11-2026</p></div></section></main></body></html>';
	}

	public static function briciola( string $dove, string $nome ): string {
		return '<li class="breadcrumb-item"><a href="' . $dove . '">' . $nome . '</a></li>';
	}

	public static function notizie(): string {
		return self::briciola( '/panoramica/Novita', 'Novità' ) . self::briciola( '/archivio-news', 'Le notizie' );
	}

	public static function allegato( int $id, string $nome ): string {
		return '<div class="box-allegato-new"><p class="box-allegato-titolo"> ' . $nome . ' </p><small>Contatore click: 3</small><a href="/pvw2/app/default/tools.php?act=viewFile&amp;id=' . $id . '">V</a><a href="/pvw2/app/default/tools.php?act=downloadFile&amp;id=' . $id . '">S</a></div>';
	}

	public static function file( string $corpo, string $nome ): array {
		return array( 200, $corpo, array( 'content-disposition' => 'attachment; filename="' . $nome . '"' ) );
	}

	public static function pdf( int $n = 1 ): string {
		return "%PDF-1.4\n% prova $n\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
	}

	public static function png(): string {
		$i = imagecreatetruecolor( 40, 30 );
		ob_start();
		imagepng( $i );
		return ob_get_clean();
	}
}
