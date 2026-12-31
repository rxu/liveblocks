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
	'ACP_LIVEBLOCKS'					=> 'Живые блоки',
	'ACP_LIVEBLOCKS_SETTINGS'			=> 'Настройки живых блоков',
	'ACP_LIVEBLOCKS_EXPLAIN'			=> 'Здесь можно включить или отключить живые блоки и задать интервал их обновления в секундах.',
	'ACP_LIVEBLOCKS_ENABLED'			=> 'Включить блок',
	'ACP_LIVEBLOCKS_INTERVAL'			=> 'Интервал обновления',
	'ACP_LIVEBLOCKS_INTERVAL_EXPLAIN'	=> 'Интервал в секундах между обновлениями, от 5 до 3600.',
]);
