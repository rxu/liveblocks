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
	'ACP_LIVEBOARDUPDATE'					=> 'Обновление доски в реальном времени',
	'ACP_LIVEBOARDUPDATE_SETTINGS'			=> 'Настройки обновления доски в реальном времени',
	'ACP_LIVEBOARDUPDATE_EXPLAIN'			=> 'Здесь можно включить или отключить блоки обновления в реальном времени и задать интервал их обновления в секундах.',
	'ACP_LIVEBOARDUPDATE_ENABLED'			=> 'Включить блок',
	'ACP_LIVEBOARDUPDATE_INTERVAL'			=> 'Интервал обновления',
	'ACP_LIVEBOARDUPDATE_INTERVAL_EXPLAIN'	=> 'Интервал в секундах между обновлениями, от 5 до 3600.',
]);
