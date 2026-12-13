<?php
/**
 * Plugin Name: Transit Depot
 * Description: Registro locale di deposito: ricevimento, ubicazioni, HOLD e partenze con rimanenze e storico.
 * Version: 0.3.0
 * Author: VLideas
 * License: GPL-2.0-or-later
 * Text Domain: transit-depot
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/includes/class-ledger.php';
require_once __DIR__ . '/includes/class-store.php';
require_once __DIR__ . '/includes/class-exchange.php';
require_once __DIR__ . '/includes/class-app.php';
register_activation_hook(__FILE__, array('TransitDepot\\App', 'activate'));
\TransitDepot\App::boot(__FILE__);
