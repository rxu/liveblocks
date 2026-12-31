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

class pm_block implements live_block_interface
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\config\config $config
	 * @param \phpbb\user          $user
	 * @param \phpbb\auth\auth     $auth
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\user $user, \phpbb\auth\auth $auth)
	{
		$this->config = $config;
		$this->user = $user;
		$this->auth = $auth;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name()
	{
		return 'pm';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_title()
	{
		return 'LIVEBOARDUPDATE_BLOCK_PM';
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available()
	{
		return $this->config['allow_privmsg'] && !empty($this->user->data['is_registered']) && ($this->auth->acl_get('u_readpm') || $this->auth->acl_get('u_sendpm'));
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_data(array $params)
	{
		return [
			'unread_count'	=> (int) $this->user->data['user_unread_privmsg'],
		];
	}
}
