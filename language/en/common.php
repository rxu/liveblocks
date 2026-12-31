<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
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
	'LIVEBOARDUPDATE_BLOCK_NOTIFICATIONS'	=> 'Notifications',
	'LIVEBOARDUPDATE_BLOCK_PM'				=> 'Private messages',
	'LIVEBOARDUPDATE_BLOCK_ONLINE'			=> 'Online users',
]);
