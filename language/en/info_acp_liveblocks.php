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
	'ACP_LIVEBLOCKS'					=> 'Live blocks',
	'ACP_LIVEBLOCKS_SETTINGS'			=> 'Live blocks settings',
	'ACP_LIVEBLOCKS_EXPLAIN'			=> 'Here you can enable or disable live blocks and set their refresh intervals in seconds.',
	'ACP_LIVEBLOCKS_ENABLED'			=> 'Enable block',
	'ACP_LIVEBLOCKS_INTERVAL'			=> 'Refresh interval',
	'ACP_LIVEBLOCKS_INTERVAL_EXPLAIN'	=> 'Interval in seconds between updates, from 5 to 3600.',
]);
