<?php

/*
Plugin Name: Auction Nudge - Your eBay Listings
Plugin URI: https://www.auctionnudge.com/wordpress-plugin
Description: Set a default eBay Username in Settings, then use the Your eBay Listings Block or Shortcode [auction-nudge].
Version: 8.4.1
Author: Joe Hawes
Author URI: https://www.auctionnudge.com/
License: GPL2
Text Domain: auction-nudge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once 'inc/config.php';
require_once 'inc/utility.php';
require_once 'inc/parameters.php';
require_once 'inc/front.php';
require_once 'inc/admin.php';
require_once 'blocks/your-ebay-listings.php';
