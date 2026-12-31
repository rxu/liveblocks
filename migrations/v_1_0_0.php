<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\migrations;

class v_1_0_0 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v330\v330'];
	}

	public function update_data()
	{
		return [
			['config.add', ['liveblocks_notifications_enabled', 1]],
			['config.add', ['liveblocks_notifications_interval', 30]],
			['config.add', ['liveblocks_pm_enabled', 1]],
			['config.add', ['liveblocks_pm_interval', 30]],
			['config.add', ['liveblocks_online_enabled', 1]],
			['config.add', ['liveblocks_online_interval', 60]],

			['module.add', ['acp', 'ACP_CAT_DOT_MODS', 'ACP_LIVEBLOCKS']],
			['module.add', ['acp', 'ACP_LIVEBLOCKS', [
				'module_basename'	=> '\rxu\liveblocks\acp\main_module',
				'module_langname'	=> 'ACP_LIVEBLOCKS_SETTINGS',
				'module_mode'		=> 'config',
				'module_auth'		=> 'ext_rxu/liveblocks && acl_a_board',
			]]],
		];
	}
}
