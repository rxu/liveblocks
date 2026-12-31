<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\acp;

class main_info
{
	public function module()
	{
		return [
			'filename'	=> '\rxu\liveblocks\acp\main_module',
			'title'		=> 'ACP_LIVEBLOCKS',
			'version'	=> '1.0.0',
			'modes'		=> [
				'config' => [
					'title'	=> 'ACP_LIVEBLOCKS_SETTINGS',
					'auth'	=> 'ext_rxu/liveblocks && acl_a_board',
					'cat'	=> ['ACP_LIVEBLOCKS'],
				],
			],
		];
	}
}
