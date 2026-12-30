<?php
/**
 * Plugin Name: WP Disable Users
 * Description: Disable accounts without deleting them: no logins, sessions, application passwords or password resets.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 1.0.0
 * Requires at least: 7.0
 * Tested up to: 7.2.0
 * Requires PHP: 8.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Plugin URI: https://github.com/thefrosty/wp-disable-users
 * Update URI: https://github.com/thefrosty/wp-disable-users
 */

namespace TheFrosty\WpDisableUsers;

defined('ABSPATH') || exit;

use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use function defined;

PluginFactory::create('wp-disable-users', __FILE__)
    ->add(new Access())
    ->add(new Admin\Profile())
    ->add(new Admin\UsersTable())
    // Composer owns updates, not WordPress.
    ->add(new DisablePluginAutoUpdates())
    ->add(new DisablePluginUpdateCheck())
    ->initialize();
