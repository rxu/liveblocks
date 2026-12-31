<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\tests\functional;

/**
 * @group functional
 */
class liveblocks_test extends \phpbb_functional_test_case
{
	/** @var array */
	protected $live_session_params = [];

	static protected function setup_extensions()
	{
		return ['rxu/liveblocks'];
	}

	protected function get_current_sid()
	{
		$sid = '';

		foreach (self::$cookieJar->all() as $cookie)
		{
			if (substr($cookie->getName(), -4) === '_sid')
			{
				$sid = $cookie->getValue();
			}
		}

		return $sid;
	}

	protected function get_session_token_data($sid)
	{
		if ($sid === '')
		{
			return false;
		}

		$db = self::get_db();
		$sql = 'SELECT s.session_user_id, u.user_form_salt
			FROM ' . SESSIONS_TABLE . ' s, ' . USERS_TABLE . " u
			WHERE s.session_id = '" . $db->sql_escape($sid) . "'
				AND u.user_id = s.session_user_id";
		$result = $db->sql_query_limit($sql, 1);
		$row = $db->sql_fetchrow($result);
		$db->sql_freeresult($result);

		return $row;
	}

	protected function get_live_session_params($force = false)
	{
		$sid = $this->get_current_sid();

		if (!$force && $sid !== '' && isset($this->live_session_params[$sid]))
		{
			return $this->live_session_params[$sid];
		}

		$row = $this->get_session_token_data($sid);

		if (!$row)
		{
			self::request('GET', 'index.php');
			$sid = $this->get_current_sid();
			$row = $this->get_session_token_data($sid);
		}

		$this->assertIsArray($row);

		$user = $this->createMock(\phpbb\user::class);
		$user->data = [
			'user_id'			=> (int) $row['session_user_id'],
			'user_form_salt'	=> (string) $row['user_form_salt'],
		];
		$user->session_id = $sid;

		$params = [
			'session_user_id'	=> (int) $row['session_user_id'],
			'session_hash'		=> \rxu\liveblocks\core\session_token::generate($user),
		];

		$this->live_session_params[$sid] = $params;

		return $params;
	}

	protected function ajax_request($path, array $params = [], $include_session = true)
	{
		if ($include_session)
		{
			$params = array_merge($this->get_live_session_params(), $params);
		}

		self::$client->setServerParameter('HTTP_X_REQUESTED_WITH', 'XMLHttpRequest');

		try
		{
			$query = $params ? '?' . http_build_query($params) : '';
			$crawler = self::request('GET', $path . $query, [], false);
		}
		finally
		{
			self::$client->setServerParameter('HTTP_X_REQUESTED_WITH', '');
		}

		return $crawler;
	}

	protected function get_json_response($expected_status = 200)
	{
		$this->assertSame($expected_status, self::$client->getResponse()->getStatus());

		$data = json_decode(self::get_content(), true);
		$this->assertIsArray($data);

		return $data;
	}

	protected function assert_live_headers()
	{
		$response = self::$client->getResponse();
		$this->assertStringContainsString('application/json', $response->getHeader('Content-Type'));
		$this->assertStringContainsString('private', $response->getHeader('Cache-Control'));
		$this->assertStringContainsString('no-store', $response->getHeader('Cache-Control'));
		$this->assertSame('nosniff', $response->getHeader('X-Content-Type-Options'));
	}

	protected function get_live_config($content)
	{
		$this->assertSame(1, preg_match('/LIVEBLOCKS_CONFIG\s*=\s*(\{.*?\});/s', $content, $matches));
		$config = json_decode($matches[1], true);
		$this->assertIsArray($config);
		$this->assertArrayHasKey('blocks', $config);

		return $config;
	}

	protected function blocks_by_name(array $config)
	{
		$blocks = [];
		foreach ($config['blocks'] as $block)
		{
			$blocks[$block['name']] = $block;
		}

		return $blocks;
	}

	protected function normalize_online_data(array $data)
	{
		$data['online_userlist'] = preg_replace('#(?:\.\./)+#', '', $data['online_userlist']);

		return $data;
	}

	protected function insert_disapprove_notification($topic_title)
	{
		$db = self::get_db();
		$type_name = 'notification.type.disapprove_post';
		$inserted_type = false;

		$sql = 'SELECT notification_type_id
			FROM ' . NOTIFICATION_TYPES_TABLE . "
			WHERE notification_type_name = '" . $db->sql_escape($type_name) . "'";
		$result = $db->sql_query($sql);
		$type_id = (int) $db->sql_fetchfield('notification_type_id');
		$db->sql_freeresult($result);

		if (!$type_id)
		{
			$sql = 'INSERT INTO ' . NOTIFICATION_TYPES_TABLE . ' ' . $db->sql_build_array('INSERT', [
				'notification_type_name'	=> $type_name,
				'notification_type_enabled'	=> 1,
			]);
			$db->sql_query($sql);
			$type_id = (int) $db->sql_nextid();
			$inserted_type = true;
		}

		$notification_data = serialize([
			'poster_id'			=> 2,
			'post_username'		=> 'admin',
			'topic_title'		=> $topic_title,
			'post_subject'		=> 'Notification subject',
			'forum_id'			=> 2,
			'disapprove_reason'	=> 'Test reason',
			'responders'		=> [],
		]);

		$sql = 'INSERT INTO ' . NOTIFICATIONS_TABLE . ' ' . $db->sql_build_array('INSERT', [
			'notification_type_id'	=> $type_id,
			'item_id'				=> 1,
			'item_parent_id'		=> 1,
			'user_id'				=> 2,
			'notification_read'		=> 0,
			'notification_time'		=> time(),
			'notification_data'		=> $notification_data,
		]);
		$db->sql_query($sql);

		return [(int) $db->sql_nextid(), $type_id, $inserted_type];
	}

	protected function delete_disapprove_notification($notification_id, $type_id, $inserted_type)
	{
		$db = self::get_db();
		$db->sql_query('DELETE FROM ' . NOTIFICATIONS_TABLE . ' WHERE notification_id = ' . (int) $notification_id);

		if ($inserted_type)
		{
			$db->sql_query('DELETE FROM ' . NOTIFICATION_TYPES_TABLE . ' WHERE notification_type_id = ' . (int) $type_id);
		}
	}

	public function test_page_config_for_guest()
	{
		$crawler = self::request('GET', 'index.php');
		$content = self::get_content();

		$this->assertStringContainsString('liveblocks.js', $content);

		$config = $this->get_live_config($content);
		$blocks = $this->blocks_by_name($config);

		$this->assertArrayHasKey('online', $blocks);
		$this->assertArrayNotHasKey('notifications', $blocks);
		$this->assertArrayNotHasKey('pm', $blocks);

		$online = $blocks['online'];
		$this->assertStringContainsString('live/online', $online['url']);
		$this->assertSame(60, $online['interval']);
		$this->assertArrayNotHasKey('params', $online);

		$this->assertSame(1, $crawler->filter('[data-liveblocks="total_online"]')->count());
		$this->assertSame(0, $crawler->filter('[data-liveblocks="online_userlist"]')->count());
	}

	public function test_guest_gets_no_scoped_online_update_on_forum_pages()
	{
		foreach (['viewforum.php?f=2', 'viewtopic.php?t=1'] as $page)
		{
			$crawler = self::request('GET', $page);
			$content = self::get_content();

			$this->assertStringNotContainsString('LIVEBLOCKS_CONFIG', $content, $page);
			$this->assertSame(0, $crawler->filter('[data-liveblocks]')->count(), $page);
		}
	}

	public function test_page_config_for_logged_in_user()
	{
		$this->login();

		$crawler = self::request('GET', 'index.php');
		$config = $this->get_live_config(self::get_content());
		$blocks = $this->blocks_by_name($config);

		$this->assertArrayHasKey('notifications', $blocks);
		$this->assertArrayHasKey('pm', $blocks);
		$this->assertArrayHasKey('online', $blocks);
		$this->assertSame(30, $blocks['notifications']['interval']);
		$this->assertSame(30, $blocks['pm']['interval']);
		$this->assertSame(60, $blocks['online']['interval']);
		$this->assertStringContainsString('live/notifications', $blocks['notifications']['url']);
		$this->assertStringContainsString('live/pm', $blocks['pm']['url']);
		$this->assertStringContainsString('live/online', $blocks['online']['url']);
		$this->assertSame(1, $crawler->filter('[data-liveblocks="total_online"]')->count());
		$this->assertSame(1, $crawler->filter('[data-liveblocks="online_userlist"]')->count());
	}

	public function test_online_block_uses_signed_scope_on_forum_scoped_pages()
	{
		$this->login();

		$scope_params = [];

		foreach (['viewforum.php?f=2', 'viewtopic.php?t=1'] as $page)
		{
			$crawler = self::request('GET', $page);
			$config = $this->get_live_config(self::get_content());
			$blocks = $this->blocks_by_name($config);

			$this->assertArrayHasKey('online', $blocks, $page);
			$this->assertArrayHasKey('notifications', $blocks, $page);
			$this->assertArrayHasKey('pm', $blocks, $page);
			// Core templates output only LOGGED_IN_USER_LIST on forum pages.
			$this->assertSame(0, $crawler->filter('[data-liveblocks="total_online"]')->count(), $page);
			$this->assertSame(1, $crawler->filter('[data-liveblocks="online_userlist"]')->count(), $page);

			$params = $blocks['online']['params'];
			$this->assertSame('forum', $params['item'], $page);
			$this->assertSame(2, $params['item_id'], $page);
			$this->assertNotEmpty($params['hash'], $page);
			$scope_params = $params;

			$this->ajax_request('app.php/live/online', $params);
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertNotEmpty($data['data']['total_online']);
			$this->assertStringContainsString('admin', $data['data']['online_userlist']);
		}

		// Forged or unsigned scope parameters must fall back to the global list.
		$this->ajax_request('app.php/live/online');
		$global = $this->get_json_response(200);

		$forged_requests = [
			['item' => 'forum', 'item_id' => $scope_params['item_id']],
			['item' => 'forum', 'item_id' => $scope_params['item_id'], 'hash' => 'invalid'],
			['item' => 'forum', 'item_id' => 9999, 'hash' => $scope_params['hash']],
			['item' => 'user', 'item_id' => 2, 'hash' => $scope_params['hash']],
		];

		foreach ($forged_requests as $params)
		{
			$this->ajax_request('app.php/live/online', $params);
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertSame(
				$this->normalize_online_data($global['data']),
				$this->normalize_online_data($data['data'])
			);
		}
	}

	public function test_ajax_endpoint_requires_ajax_header()
	{
		self::request('GET', 'app.php/live/notifications', [], false);
		$data = $this->get_json_response(403);

		$this->assertSame([
			'success'	=> false,
			'block'		=> 'notifications',
			'error'		=> 'ajax_only',
		], $data);
		$this->assert_live_headers();
	}

	public function test_ajax_unknown_block_returns_not_found()
	{
		$this->ajax_request('app.php/live/missing_block');
		$data = $this->get_json_response(404);

		$this->assertSame([
			'success'	=> false,
			'block'		=> 'missing_block',
			'error'		=> 'not_found',
		], $data);
		$this->assert_live_headers();
	}

	public function test_ajax_guest_blocks()
	{
		$this->ajax_request('app.php/live/notifications');
		$data = $this->get_json_response(403);
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'notifications',
			'error'		=> 'unavailable',
		], $data);
		$this->assert_live_headers();

		$this->ajax_request('app.php/live/pm');
		$data = $this->get_json_response(403);
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'pm',
			'error'		=> 'unavailable',
		], $data);
		$this->assert_live_headers();

		$this->ajax_request('app.php/live/online');
		$data = $this->get_json_response(200);
		$this->assert_live_headers();
		$this->assertSame(['success', 'block', 'data', 'time'], array_keys($data));
		$this->assertTrue($data['success']);
		$this->assertSame('online', $data['block']);
		$this->assertIsArray($data['data']);
		$this->assertArrayHasKey('total_online', $data['data']);
		$this->assertArrayHasKey('online_userlist', $data['data']);
		$this->assertIsString($data['data']['total_online']);
		$this->assertNotEmpty($data['data']['total_online']);
		$this->assertSame('', $data['data']['online_userlist']);
		$this->assertStringNotContainsString('mode=viewprofile', $data['data']['online_userlist']);
		$this->assertIsInt($data['time']);
	}

	public function test_ajax_pm_returns_unread_count()
	{
		$this->login();

		$db = self::get_db();
		$db->sql_query('UPDATE ' . USERS_TABLE . ' SET user_unread_privmsg = 3 WHERE user_id = 2');

		try
		{
			$this->ajax_request('app.php/live/pm');
			$data = $this->get_json_response(200);
			$this->assert_live_headers();

			$this->assertSame(['success', 'block', 'data', 'time'], array_keys($data));
			$this->assertTrue($data['success']);
			$this->assertSame('pm', $data['block']);
			$this->assertSame(['unread_count' => 3], $data['data']);
			$this->assertIsInt($data['time']);
		}
		finally
		{
			$db->sql_query('UPDATE ' . USERS_TABLE . ' SET user_unread_privmsg = 0 WHERE user_id = 2');
		}
	}

	public function test_ajax_requires_current_session_binding()
	{
		$this->login();

		$session_params = $this->get_live_session_params(true);

		$this->ajax_request('app.php/live/pm', $session_params, false);
		$data = $this->get_json_response(200);
		$this->assertTrue($data['success']);

		$invalid_params = [
			[],
			['session_user_id' => 3, 'session_hash' => $session_params['session_hash']],
			['session_user_id' => $session_params['session_user_id'], 'session_hash' => 'invalid'],
		];

		foreach ($invalid_params as $params)
		{
			$this->ajax_request('app.php/live/pm', $params, false);
			$data = $this->get_json_response(403);
			$this->assertSame([
				'success'	=> false,
				'block'		=> 'pm',
				'error'		=> 'session_mismatch',
			], $data);
		}

		// A stale page must not receive data after switching the account.
		$this->logout();
		$this->ajax_request('app.php/live/online', $session_params, false);
		$data = $this->get_json_response(403);
		$this->assertSame('session_mismatch', $data['error']);
	}

	public function test_ajax_online_returns_current_user()
	{
		$this->login();

		$this->ajax_request('app.php/live/online');
		$data = $this->get_json_response(200);
		$this->assert_live_headers();

		$this->assertTrue($data['success']);
		$this->assertSame('online', $data['block']);
		$this->assertStringContainsString('admin', $data['data']['online_userlist']);
		$this->assertStringContainsString('mode=viewprofile', $data['data']['online_userlist']);
		$this->assertNotEmpty($data['data']['total_online']);
		$baseline = $data['data'];

		// A forged item/item_id filter must not change the global online list.
		$forged_requests = [
			['item' => 'user', 'item_id' => 2],
			['item' => 'forum', 'item_id' => 1],
			['item' => 'topic', 'item_id' => 1],
			['item' => 'Bad-Item', 'item_id' => -3],
		];

		foreach ($forged_requests as $params)
		{
			$this->ajax_request('app.php/live/online', $params);
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertSame(
				$this->normalize_online_data($baseline),
				$this->normalize_online_data($data['data'])
			);
		}
	}

	public function test_ajax_notifications_returns_template_and_mark_all_url()
	{
		$this->login();

		$this->ajax_request('app.php/live/notifications');
		$data = $this->get_json_response(200);
		$this->assert_live_headers();

		$this->assertSame(['success', 'block', 'data', 'time'], array_keys($data));
		$this->assertTrue($data['success']);
		$this->assertSame('notifications', $data['block']);
		$this->assertIsArray($data['data']);
		$this->assertArrayHasKey('unread_count', $data['data']);
		$this->assertArrayHasKey('html', $data['data']);
		$this->assertArrayHasKey('mark_all_url', $data['data']);
		$this->assertArrayHasKey('mark_all_label', $data['data']);
		$this->assertIsInt($data['data']['unread_count']);
		$this->assertIsString($data['data']['html']);
		$this->assertStringContainsString('ucp.php?i=ucp_notifications&mode=notification_list&mark=all&token=', $data['data']['mark_all_url']);
		$this->assertNotEmpty($data['data']['mark_all_label']);
	}

	public function test_ajax_notifications_rebuilds_mark_read_redirect()
	{
		$this->login();

		list($notification_id, $type_id, $inserted_type) = $this->insert_disapprove_notification('Redirect test topic');

		try
		{
			$this->ajax_request('app.php/live/notifications', [
				'page'	=> '/viewtopic.php?f=2&t=3',
			]);
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertStringContainsString(
				'redirect=' . urlencode('viewtopic.php?f=2&t=3'),
				$data['data']['html']
			);
			$this->assertSame(1, preg_match(
				'/mark_notification=' . $notification_id . '[^"\']*redirect=viewtopic\.php%3Ff%3D2%26t%3D3/',
				$data['data']['html']
			));

			$unsafe_pages = [
				'http://evil.example/viewtopic.php',
				'//evil.example/viewtopic.php',
				'/../secret',
				'/%2e%2e/secret',
				'/%252e%252e/secret',
				'/..%5csecret',
				'/viewtopic.php%0d%0aX-Test: injected',
				'/viewtopic.php?f=2;t=3',
				'/viewtopic.php?f=2&t=3%0d%0aX-Test: injected',
			];

			foreach ($unsafe_pages as $page)
			{
				$this->ajax_request('app.php/live/notifications', [
					'page'	=> $page,
				]);
				$data = $this->get_json_response(200);
				$this->assertTrue($data['success']);
				$this->assertSame(1, preg_match(
					'/mark_notification=' . $notification_id . '[^"\']*redirect=index\.php/',
					$data['data']['html']
				), $page);
			}
		}
		finally
		{
			$this->delete_disapprove_notification($notification_id, $type_id, $inserted_type);
		}
	}

	public function test_ajax_blocks_do_not_leak_other_users_data()
	{
		$db = self::get_db();
		$this->create_user('securityuser');

		list($notification_id, $type_id, $inserted_type) = $this->insert_disapprove_notification('Private admin notification');
		$db->sql_query('UPDATE ' . USERS_TABLE . ' SET user_unread_privmsg = 3 WHERE user_id = 2');

		try
		{
			$this->login('securityuser');

			$this->ajax_request('app.php/live/pm');
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertSame(['unread_count' => 0], $data['data']);

			$this->ajax_request('app.php/live/notifications');
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertStringNotContainsString('Private admin notification', $data['data']['html']);
			$this->assertStringNotContainsString('mark_notification=' . $notification_id, $data['data']['html']);
		}
		finally
		{
			$this->delete_disapprove_notification($notification_id, $type_id, $inserted_type);
			$db->sql_query('UPDATE ' . USERS_TABLE . ' SET user_unread_privmsg = 0 WHERE user_id = 2');
		}
	}

	public function test_ajax_online_respects_hidden_user_visibility()
	{
		$db = self::get_db();
		$hidden_user_id = (int) $this->create_user('hiddenuser');
		$db->sql_query('UPDATE ' . USERS_TABLE . ' SET user_allow_viewonline = 0 WHERE user_id = ' . $hidden_user_id);
		$this->purge_cache();

		self::$client->restart();
		$this->login('hiddenuser');

		$sql = 'SELECT session_viewonline
			FROM ' . SESSIONS_TABLE . '
			WHERE session_user_id = ' . $hidden_user_id . '
			ORDER BY session_time DESC';
		$result = $db->sql_query_limit($sql, 1);
		$viewonline = (int) $db->sql_fetchfield('session_viewonline');
		$db->sql_freeresult($result);
		$this->assertSame(0, $viewonline);

		// Guests must not see a hidden user in the online list.
		self::$client->restart();
		$this->ajax_request('app.php/live/online');
		$data = $this->get_json_response(200);
		$this->assertTrue($data['success']);
		$this->assertStringNotContainsString('hiddenuser', $data['data']['online_userlist']);

		// A regular user without u_viewonline must not see a hidden user either.
		$this->create_user('securityviewer');
		$this->login('securityviewer');
		$this->ajax_request('app.php/live/online');
		$data = $this->get_json_response(200);
		$this->assertTrue($data['success']);
		$this->assertStringContainsString('securityviewer', $data['data']['online_userlist']);
		$this->assertStringNotContainsString('hiddenuser', $data['data']['online_userlist']);
		$baseline = $data['data'];

		// Forging item=user with the hidden user's id must not reveal whether
		// that hidden user is online (neither via the userlist nor the total).
		$this->ajax_request('app.php/live/online', [
			'item'		=> 'user',
			'item_id'	=> $hidden_user_id,
		]);
		$data = $this->get_json_response(200);
		$this->assertTrue($data['success']);
		$this->assertSame(
			$this->normalize_online_data($baseline),
			$this->normalize_online_data($data['data'])
		);
		$this->assertStringNotContainsString('hiddenuser', $data['data']['online_userlist']);

		// An administrator with u_viewonline can see hidden users as in core.
		self::$client->restart();
		$this->login();
		$this->ajax_request('app.php/live/online');
		$data = $this->get_json_response(200);
		$this->assertTrue($data['success']);
		$this->assertStringContainsString('hiddenuser', $data['data']['online_userlist']);
	}

	public function test_online_requires_viewonline_permission()
	{
		$db = self::get_db();
		$user_id = (int) $this->create_user('noprofileuser');

		$sql = 'SELECT auth_option_id
			FROM ' . ACL_OPTIONS_TABLE . "
			WHERE auth_option = 'u_viewprofile'";
		$result = $db->sql_query_limit($sql, 1);
		$option_id = (int) $db->sql_fetchfield('auth_option_id');
		$db->sql_freeresult($result);
		$this->assertGreaterThan(0, $option_id);

		$sql = 'INSERT INTO ' . ACL_USERS_TABLE . ' ' . $db->sql_build_array('INSERT', [
			'user_id'			=> $user_id,
			'forum_id'			=> 0,
			'auth_option_id'	=> $option_id,
			'auth_role_id'		=> 0,
			'auth_setting'		=> ACL_NEVER,
		]);
		$db->sql_query($sql);
		$db->sql_query('UPDATE ' . USERS_TABLE . " SET user_permissions = '' WHERE user_id = " . $user_id);
		$this->purge_cache();

		try
		{
			$this->login('noprofileuser');

			$crawler = self::request('GET', 'index.php');
			$this->assertSame(1, $crawler->filter('[data-liveblocks="total_online"]')->count());
			$this->assertSame(0, $crawler->filter('[data-liveblocks="online_userlist"]')->count());

			$this->ajax_request('app.php/live/online');
			$data = $this->get_json_response(200);
			$this->assertTrue($data['success']);
			$this->assertNotEmpty($data['data']['total_online']);
			$this->assertSame('', $data['data']['online_userlist']);
			$this->assertStringNotContainsString('mode=viewprofile', $data['data']['online_userlist']);
		}
		finally
		{
			$db->sql_query('DELETE FROM ' . ACL_USERS_TABLE . '
				WHERE user_id = ' . $user_id . '
					AND auth_option_id = ' . $option_id . '
					AND auth_role_id = 0');
			$db->sql_query('UPDATE ' . USERS_TABLE . " SET user_permissions = '' WHERE user_id = " . $user_id);
			$this->purge_cache();
		}
	}

	public function test_disabled_block_is_omitted_and_unavailable()
	{
		$db = self::get_db();
		$db->sql_query('UPDATE ' . CONFIG_TABLE . " SET config_value = '0' WHERE config_name = 'liveblocks_pm_enabled'");
		$this->purge_cache();

		try
		{
			$this->login();

			self::request('GET', 'index.php');
			$config = $this->get_live_config(self::get_content());
			$blocks = $this->blocks_by_name($config);
			$this->assertArrayNotHasKey('pm', $blocks);
			$this->assertArrayHasKey('notifications', $blocks);
			$this->assertArrayHasKey('online', $blocks);

			$this->ajax_request('app.php/live/pm');
			$data = $this->get_json_response(403);
			$this->assertSame([
				'success'	=> false,
				'block'		=> 'pm',
				'error'		=> 'unavailable',
			], $data);
		}
		finally
		{
			$db->sql_query('UPDATE ' . CONFIG_TABLE . " SET config_value = '1' WHERE config_name = 'liveblocks_pm_enabled'");
			$this->purge_cache();
		}
	}
}
