<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\migrations;

class v_1_0_0 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v330\v330'];
	}

	public function update_data()
	{
		return [
			['config.add', ['liveboardupdate_notifications_enabled', 1]],
			['config.add', ['liveboardupdate_notifications_interval', 30]],
			['config.add', ['liveboardupdate_pm_enabled', 1]],
			['config.add', ['liveboardupdate_pm_interval', 30]],
			['config.add', ['liveboardupdate_online_enabled', 1]],
			['config.add', ['liveboardupdate_online_interval', 60]],

			['module.add', ['acp', 'ACP_CAT_DOT_MODS', 'ACP_LIVEBOARDUPDATE']],
			['module.add', ['acp', 'ACP_LIVEBOARDUPDATE', [
				'module_basename'	=> '\rxu\liveboardupdate\acp\main_module',
				'module_langname'	=> 'ACP_LIVEBOARDUPDATE_SETTINGS',
				'module_mode'		=> 'config',
				'module_auth'		=> 'ext_rxu/liveboardupdate && acl_a_board',
			]]],
		];
	}
}
