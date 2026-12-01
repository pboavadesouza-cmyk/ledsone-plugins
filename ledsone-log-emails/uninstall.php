<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

wp_clear_scheduled_hook( 'lo_ml_limpeza' );
delete_option( 'lo_ml_db' );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lo_mail_log" );
