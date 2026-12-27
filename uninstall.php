<?php
/**
 * Toglie i dati del plugin. I contenuti copiati restano; i rinvii dai vecchi indirizzi finiscono con il plugin.
 *
 * @package ImportaPVW
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function ipvw_disinstalla(): void {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ipvw_voci" ); // phpcs:ignore WordPress.DB
	foreach ( array( 'ipvw_stato', 'ipvw_ferma', 'ipvw_esito', 'ipvw_tabella' ) as $ipvw_opzione ) {
		delete_option( $ipvw_opzione );
	}
	foreach ( array( '_ipvw_chiave', '_ipvw_importazione', '_ipvw_impronta', '_ipvw_sezione' ) as $ipvw_dato ) {
		delete_post_meta_by_key( $ipvw_dato );
	}
	wp_clear_scheduled_hook( 'ipvw_prosegui' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ipvw_sito ) {
		switch_to_blog( $ipvw_sito );
		ipvw_disinstalla();
		restore_current_blog();
	}
} else {
	ipvw_disinstalla();
}
