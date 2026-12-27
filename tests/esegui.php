<?php
/**
 * Avvia le prove: WP_PERCORSO=/percorso/del/wordpress/di/prova php tests/esegui.php
 *
 * WordPress va aperto fuori da ogni funzione, perché usa variabili globali: per questo non basta il "bootstrap" di
 * PHPUnit. Le prove cancellano articoli, pagine e file: per sicurezza partono solo se il wp-config.php di quel
 * WordPress contiene define( 'IPVW_SITO_DI_PROVA', true );
 */

$ipvw_wp = getenv( 'WP_PERCORSO' );
if ( ! $ipvw_wp || ! is_file( "$ipvw_wp/wp-load.php" ) ) {
	exit( "Indica un WordPress di prova con la variabile WP_PERCORSO.\n" );
}
$_SERVER['HTTP_HOST']       = '127.0.0.1';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD']  = 'GET';
require "$ipvw_wp/wp-load.php";
if ( ! defined( 'IPVW_SITO_DI_PROVA' ) || ! IPVW_SITO_DI_PROVA ) {
	exit( "Questo WordPress non è di prova: mi fermo.\n" );
}
require_once ABSPATH . 'wp-admin/includes/admin.php';
if ( ! defined( 'ImportaPVW\VERSIONE' ) ) {
	require dirname( __DIR__ ) . '/importa-prima-visione-web.php';
}
ImportaPVW\Archivio::prepara();

require getenv( 'PHPUNIT_AUTOLOAD' ) ?: dirname( __DIR__ ) . '/vendor/autoload.php';
require __DIR__ . '/SitoFinto.php';
chdir( dirname( __DIR__ ) );
exit( ( new PHPUnit\TextUI\Application() )->run( $_SERVER['argv'] ) );
