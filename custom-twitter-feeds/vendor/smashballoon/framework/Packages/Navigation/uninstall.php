<?php

/**
 * Include from a family plugin's uninstall routine where it deletes its data (Preserve off):
 *
 *     $sb_nav = __DIR__ . '/vendor/smashballoon/framework/Packages/Navigation/uninstall.php';
 *     file_exists( $sb_nav ) && include $sb_nav;
 *
 * When it is the last family plugin on disk, this removes the family's shared nav state and
 * every support user (NavManager::uninstall). Works without the plugin's autoloader.
 *
 * @package Smashballoon\Framework\Packages\Navigation
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Navigation;

if (!defined('ABSPATH')) {
    exit;
}
class_exists(NavManager::class) || require_once __DIR__ . '/NavManager.php';
class_exists(TempLogin::class) || require_once __DIR__ . '/TempLogin.php';
// <plugin>/vendor/smashballoon/framework/Packages/Navigation: five levels up is the plugin folder.
NavManager::uninstall(basename(dirname(__DIR__, 5)));
