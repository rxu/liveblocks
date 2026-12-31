<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\acp;

class main_info
{
	public function module()
	{
		return [
			'filename'	=> '\rxu\liveboardupdate\acp\main_module',
			'title'		=> 'ACP_LIVEBOARDUPDATE',
			'version'	=> '1.0.0',
			'modes'		=> [
				'config' => [
					'title'	=> 'ACP_LIVEBOARDUPDATE_SETTINGS',
					'auth'	=> 'ext_rxu/liveboardupdate && acl_a_board',
					'cat'	=> ['ACP_LIVEBOARDUPDATE'],
				],
			],
		];
	}
}
