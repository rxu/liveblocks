<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

/**
 * @ignore
 */
if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = [];
}

$lang = array_merge($lang, [
	'LIVEBLOCKS_BLOCK_NOTIFICATIONS'	=> 'Notifications',
	'LIVEBLOCKS_BLOCK_PM'				=> 'Private messages',
	'LIVEBLOCKS_BLOCK_ONLINE'			=> 'Online users',
]);
