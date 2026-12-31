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
	'ACP_LIVEBOARDUPDATE'					=> 'Live board update',
	'ACP_LIVEBOARDUPDATE_SETTINGS'			=> 'Live board update settings',
	'ACP_LIVEBOARDUPDATE_EXPLAIN'			=> 'Here you can enable or disable live update blocks and set their refresh intervals in seconds.',
	'ACP_LIVEBOARDUPDATE_ENABLED'			=> 'Enable block',
	'ACP_LIVEBOARDUPDATE_INTERVAL'			=> 'Refresh interval',
	'ACP_LIVEBOARDUPDATE_INTERVAL_EXPLAIN'	=> 'Interval in seconds between updates, from 5 to 3600.',
]);
