<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\blocks;

class online_block implements live_block_interface
{
	/** @var \phpbb\config\config */
	protected $config;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\config\config $config
	 */
	public function __construct(\phpbb\config\config $config)
	{
		$this->config = $config;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name()
	{
		return 'online';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_title()
	{
		return 'LIVEBOARDUPDATE_BLOCK_ONLINE';
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available()
	{
		return !empty($this->config['load_online']) && !empty($this->config['load_online_time']);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_data(array $params)
	{
		$item = isset($params['item']) ? $params['item'] : 'forum';
		$item_id = isset($params['item_id']) ? (int) $params['item_id'] : 0;

		$online_users = obtain_users_online($item_id, $item);
		$online_strings = obtain_users_online_string($online_users, $item_id, $item);

		return [
			'total_online'		=> $online_strings['l_online_users'],
			'online_userlist'	=> $online_strings['online_userlist'],
		];
	}
}
