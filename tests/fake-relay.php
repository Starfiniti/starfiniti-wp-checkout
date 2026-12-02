<?php
/**
 * Test store only: prints the page the stand-in page builder drew ahead of time.
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A whole page.
echo $GLOBALS['sfco_fake_page'] ?? '';
