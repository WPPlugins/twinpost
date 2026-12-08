<?php
/**
 * Removes plugin data on uninstall.
 *
 * @package Twinpost
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'twinpost_settings' );
