<?php
/**
 * Plugin Name:       Importa da Prima Visione Web
 * Plugin URI:        https://github.com/comleoita/wordpress_primavisioneweb_importer
 * Description:       Porta in WordPress notizie, pagine, immagini e documenti di un sito scolastico realizzato con Prima Visione Web.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            comleoita
 * Author URI:        https://github.com/comleoita
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       importa-prima-visione-web
 *
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

const VERSIONE = '0.1.0';
const FILE     = __FILE__;

foreach ( array( 'errore', 'rete', 'html', 'lettore', 'archivio', 'media', 'tema', 'importatore', 'rinvii', 'pagina' ) as $ipvw_file ) {
	require_once __DIR__ . "/includes/class-$ipvw_file.php";
}
unset( $ipvw_file );

register_activation_hook( __FILE__, array( Archivio::class, 'prepara' ) );
register_deactivation_hook( __FILE__, array( Importatore::class, 'ferma_cron' ) );

Importatore::registra();
Rinvii::registra();
if ( is_admin() ) {
	Pagina::registra();
}
