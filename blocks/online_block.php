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

	/** @var \phpbb\auth\auth */
	protected $auth;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\config\config $config
	 * @param \phpbb\auth\auth     $auth
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\auth\auth $auth)
	{
		$this->config = $config;
		$this->auth = $auth;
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
		// Always serve the global online list. An item/item_id filter supplied
		// by the request is never trusted, as obtain_users_online() uses it in
		// SQL and would allow probing hidden users, restricted forums or
		// invalid session columns.
		$online_users = obtain_users_online(0, 'forum');

		// Match core page_header(): the user list is only exposed together with
		// the "Who is online" link when the user may view online users.
		$can_view_online_users = $this->auth->acl_gets('u_viewprofile', 'a_user', 'a_useradd', 'a_userdel');

		if (!$can_view_online_users)
		{
			$online_users['online_users'] = [];
		}

		$online_strings = obtain_users_online_string($online_users, 0, 'forum');

		return [
			'total_online'		=> $online_strings['l_online_users'],
			'online_userlist'	=> $can_view_online_users ? $online_strings['online_userlist'] : '',
		];
	}
}
