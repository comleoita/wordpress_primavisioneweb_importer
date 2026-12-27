<?php
/** Crea dist/importa-prima-visione-web-<versione>.zip, da caricare in WordPress: php strumenti/crea-zip.php */

$radice   = dirname( __DIR__ );
$nome     = 'importa-prima-visione-web';
$versione = preg_match( '/^ \* Version:\s+(\S+)/m', file_get_contents( "$radice/$nome.php" ), $m ) ? $m[1] : exit( "Manca la versione.\n" );
if ( ! str_contains( file_get_contents( "$radice/$nome.php" ), "VERSIONE = '$versione'" ) || ! str_contains( file_get_contents( "$radice/readme.txt" ), "Stable tag: $versione" ) ) {
	exit( "La versione non è la stessa nel file principale e in readme.txt.\n" );
}
$file = array( "$nome.php", 'uninstall.php', 'readme.txt', 'LICENSE' );
foreach ( array( 'includes', 'assets' ) as $cartella ) {
	foreach ( glob( "$radice/$cartella/*.{php,js,css}", GLOB_BRACE ) as $f ) {
		$file[] = "$cartella/" . basename( $f );
	}
}
@mkdir( "$radice/dist" );
$dove = "$radice/dist/$nome-$versione.zip";
@unlink( $dove );
$zip = new ZipArchive();
if ( true !== $zip->open( $dove, ZipArchive::CREATE ) ) {
	exit( "Non riesco a scrivere $dove.\n" );
}
foreach ( $file as $f ) {
	$zip->addFile( "$radice/$f", "$nome/$f" );
}
$zip->close();
echo "$dove (" . count( $file ) . " file)\n";
