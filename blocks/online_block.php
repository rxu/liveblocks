<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\blocks;

class online_block implements live_block_interface
{
	/** Supported item id for forum-scoped online lists */
	const SCOPE_ITEM_FORUM = 'forum';

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\request\request_interface */
	protected $request;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\config\config               $config
	 * @param \phpbb\auth\auth                   $auth
	 * @param \phpbb\request\request_interface  $request
	 * @param \phpbb\user                        $user
	 * @param \phpbb\db\driver\driver_interface $db
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\auth\auth $auth, \phpbb\request\request_interface $request, \phpbb\user $user, \phpbb\db\driver\driver_interface $db)
	{
		$this->config = $config;
		$this->auth = $auth;
		$this->request = $request;
		$this->user = $user;
		$this->db = $db;
	}

	/**
	 * Build a session-bound token for an online list restricted to an item.
	 *
	 * @param string       $item    Session item name
	 * @param int          $item_id Item id
	 * @param \phpbb\user  $user    User object
	 * @return string Empty string when the session cannot sign tokens
	 */
	public static function get_scope_hash($item, $item_id, \phpbb\user $user)
	{
		$salt = (string) ($user->data['user_form_salt'] ?? '');

		if ((int) $user->data['user_id'] === ANONYMOUS || $salt === '')
		{
			return '';
		}

		$link_name = self::get_scope_link_name($item, $item_id) . '|' . (string) $user->session_id;

		return substr(hash_hmac('sha256', $link_name, $salt), 0, 16);
	}

	/**
	 * Validate a session-bound online list scope token.
	 *
	 * @param string       $hash    Token from the request
	 * @param string       $item    Session item name
	 * @param int          $item_id Item id
	 * @param \phpbb\user  $user    User object
	 * @return bool
	 */
	public static function is_valid_scope_hash($hash, $item, $item_id, \phpbb\user $user)
	{
		$expected = self::get_scope_hash($item, $item_id, $user);

		return $expected !== '' && hash_equals($expected, (string) $hash);
	}

	/**
	 * Build the link hash name for an online list scope.
	 *
	 * @param string $item    Session item name
	 * @param int    $item_id Item id
	 * @return string
	 */
	protected static function get_scope_link_name($item, $item_id)
	{
		return 'liveblocks_online_' . $item . '_' . (int) $item_id;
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
		return 'LIVEBLOCKS_BLOCK_ONLINE';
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
		$item = self::SCOPE_ITEM_FORUM;
		$item_id = 0;

		// A forum-scoped online list is only accepted together with a token
		// generated when core rendered that same page for this session. Never
		// trust raw client item/item_id values: obtain_users_online() uses them
		// in SQL, which would allow probing hidden users, restricted forums or
		// invalid session columns.
		$request_item = $this->request->variable('item', '');
		$request_item_id = (int) $this->request->variable('item_id', 0);
		$request_hash = $this->request->variable('hash', '');

		if ($request_item === self::SCOPE_ITEM_FORUM && $request_item_id > 0 && self::is_valid_scope_hash($request_hash, $request_item, $request_item_id, $this->user) && $this->can_view_forum($request_item_id))
		{
			$item_id = $request_item_id;
		}

		$online_users = obtain_users_online($item_id, $item);

		// Match core page_header(): the user list is only exposed together with
		// the "Who is online" link when the user may view online users.
		$can_view_online_users = $this->auth->acl_gets('u_viewprofile', 'a_user', 'a_useradd', 'a_userdel');

		if (!$can_view_online_users)
		{
			$online_users['online_users'] = [];
		}

		$online_strings = obtain_users_online_string($online_users, $item_id, $item);

		return [
			'total_online'		=> $online_strings['l_online_users'],
			'online_userlist'	=> $can_view_online_users ? $online_strings['online_userlist'] : '',
		];
	}

	/**
	 * Re-check current access to a forum scope, mirroring viewforum/viewtopic.
	 *
	 * @param int $forum_id Forum id from a signed scope token
	 * @return bool
	 */
	protected function can_view_forum($forum_id)
	{
		$forum_id = (int) $forum_id;

		$sql = 'SELECT forum_id, forum_password, forum_type, forum_link
			FROM ' . FORUMS_TABLE . '
			WHERE ' . $this->db->sql_build_array('SELECT', ['forum_id' => $forum_id]);
		$result = $this->db->sql_query($sql);
		$forum_data = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$forum_data)
		{
			return false;
		}

		if (!$this->auth->acl_gets('f_list', 'f_list_topics', 'f_read', $forum_id))
		{
			return false;
		}

		if ((int) $forum_data['forum_type'] === FORUM_LINK && !empty($forum_data['forum_link']) && !$this->auth->acl_get('f_read', $forum_id))
		{
			return false;
		}

		if (!empty($forum_data['forum_password']) && !$this->has_forum_access($forum_id))
		{
			return false;
		}

		return true;
	}

	/**
	 * Check whether the current session has unlocked a passworded forum.
	 *
	 * @param int $forum_id Forum id
	 * @return bool
	 */
	protected function has_forum_access($forum_id)
	{
		$sql = 'SELECT forum_id
			FROM ' . FORUMS_ACCESS_TABLE . '
			WHERE ' . $this->db->sql_build_array('SELECT', [
				'forum_id'		=> (int) $forum_id,
				'user_id'		=> (int) $this->user->data['user_id'],
				'session_id'	=> (string) $this->user->session_id,
			]);
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return !empty($row);
	}
}
