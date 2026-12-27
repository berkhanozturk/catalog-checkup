<?php
/**
 * Remove all plugin data when the plugin is deleted from the Plugins screen.
 *
 * @package CatalogCheckup
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'catalogcheckup_run' );
delete_option( 'catalogcheckup_hidden_tips' );
delete_post_meta_by_key( '_catalogcheckup_result' );

// Names used by version 1.0.0.
delete_option( 'ccu_run' );
delete_post_meta_by_key( '_ccu_result' );
