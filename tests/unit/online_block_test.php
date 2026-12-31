<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\tests\unit;

class online_block_test extends \phpbb_test_case
{
	/** @var array */
	protected $queries = [];

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\user|\PHPUnit\Framework\MockObject\MockObject */
	protected $user;

	/** @var \phpbb\auth\auth|\PHPUnit\Framework\MockObject\MockObject */
	protected $auth;

	/** @var \phpbb\request\request_interface|\PHPUnit\Framework\MockObject\MockObject */
	protected $request;

	/** @var array */
	protected $request_vars = [];

	protected function setUp(): void
	{
		parent::setUp();

		global $config, $db, $user, $auth, $phpbb_dispatcher, $phpbb_path_helper, $_SID, $_EXTRA_URL;

		$this->queries = [];
		$this->request_vars = [];
		$this->config = new \phpbb\config\config([
			'load_online'			=> 1,
			'load_online_time'		=> 5,
			'load_online_guests'	=> 0,
		]);
		$config = $this->config;

		$result = new \stdClass();
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')
			->willReturnCallback(function ($sql) use ($result)
			{
				$this->queries[] = $sql;

				return $result;
			});
		$db->method('sql_fetchrow')
			->willReturn(false);
		$db->method('sql_freeresult')
			->willReturn(null);

		$lang = [
			'NO_ONLINE_USERS'	=> 'No online users',
			'REGISTERED_USERS'	=> 'Registered users',
			'BROWSING_FORUM'	=> 'Browsing forum %s',
			'BROWSING_TOPIC'	=> 'Browsing topic %s',
		];

		$this->user = $this->createMock(\phpbb\user::class);
		$this->user->data = [
			'user_id'			=> 2,
			'user_form_salt'	=> 'test_form_salt',
		];
		$this->user->session_id = 'test_session';
		$this->user->method('__get')
			->willReturnCallback(function ($name) use ($lang)
			{
				return ($name === 'lang') ? $lang : null;
			});
		$this->user->method('lang')
			->willReturnCallback(function ($key)
			{
				$args = array_slice(func_get_args(), 1);

				return $key . ($args ? ':' . implode(',', $args) : '');
			});
		$user = $this->user;

		$this->auth = $this->createMock(\phpbb\auth\auth::class);
		$this->auth->method('acl_gets')
			->willReturn(true);
		$this->auth->method('acl_get')
			->willReturn(true);
		$auth = $this->auth;

		$this->request = $this->createMock(\phpbb\request\request_interface::class);
		$this->request->method('variable')
			->willReturnCallback(function ($name, $default = '')
			{
				return array_key_exists($name, $this->request_vars) ? $this->request_vars[$name] : $default;
			});

		$phpbb_dispatcher = new \phpbb_mock_event_dispatcher();
		$phpbb_path_helper = null;
		$_SID = '';
		$_EXTRA_URL = [];
	}

	protected function get_block(?array $config = null)
	{
		return new \rxu\liveboardupdate\blocks\online_block(
			$config === null ? $this->config : new \phpbb\config\config($config),
			$this->auth,
			$this->request,
			$this->user
		);
	}

	public function test_get_name_and_title()
	{
		$block = $this->get_block();

		$this->assertSame('online', $block->get_name());
		$this->assertSame('LIVEBOARDUPDATE_BLOCK_ONLINE', $block->get_title());
	}

	public function is_available_data()
	{
		return [
			[['load_online' => 1, 'load_online_time' => 5], true],
			[['load_online' => 0, 'load_online_time' => 5], false],
			[['load_online' => 1, 'load_online_time' => 0], false],
			[['load_online' => 1], false],
			[[], false],
		];
	}

	/**
	 * @dataProvider is_available_data
	 */
	public function test_is_available(array $config, $expected)
	{
		$block = $this->get_block($config);

		$this->assertSame($expected, $block->is_available());
	}

	public function test_get_data_defaults()
	{
		$block = $this->get_block();
		$data = $block->get_data([]);

		$this->assertArrayHasKey('total_online', $data);
		$this->assertArrayHasKey('online_userlist', $data);
		$this->assertStringContainsString('ONLINE_USERS_TOTAL', $data['total_online']);
		$this->assertStringContainsString('No online users', $data['online_userlist']);
		$this->assertStringContainsString('Registered users', $data['online_userlist']);
		$this->assertStringNotContainsString('session_forum_id =', $this->queries[0]);
		$this->assertStringNotContainsString('session_topic_id', $this->queries[0]);
	}

	public function test_get_data_ignores_client_item_filter()
	{
		$block = $this->get_block();

		$filters = [
			['item' => 'user', 'item_id' => 2],
			['item' => 'forum', 'item_id' => 5],
			['item' => 'forum', 'item_id' => 5, 'hash' => 'invalid'],
			['item' => 'topic', 'item_id' => 5],
			['item' => 'missing_column', 'item_id' => 5],
			[
				'item'		=> 'user',
				'item_id'	=> 2,
				'hash'		=> \rxu\liveboardupdate\blocks\online_block::get_scope_hash('user', 2, $this->user),
			],
		];

		foreach ($filters as $filter)
		{
			$this->request_vars = $filter;
			$data = $block->get_data([]);
			$sql = end($this->queries);

			$this->assertStringNotContainsString('session_user_id = 2', $sql);
			$this->assertStringNotContainsString('session_forum_id =', $sql);
			$this->assertStringNotContainsString('session_topic_id', $sql);
			$this->assertStringNotContainsString('session_missing_column_id', $sql);
			$this->assertStringContainsString('ONLINE_USERS_TOTAL', $data['total_online']);
			$this->assertStringNotContainsString('Browsing', $data['online_userlist']);
			$this->assertStringContainsString('No online users', $data['online_userlist']);
		}
	}

	public function test_get_data_uses_signed_forum_scope()
	{
		$this->request_vars = [
			'item'		=> 'forum',
			'item_id'	=> 5,
			'hash'		=> \rxu\liveboardupdate\blocks\online_block::get_scope_hash('forum', 5, $this->user),
		];

		$block = $this->get_block();
		$data = $block->get_data([]);

		$this->assertStringContainsString('session_forum_id = 5', $this->queries[0]);
		$this->assertStringNotContainsString('session_user_id =', $this->queries[0]);
		$this->assertStringContainsString('Browsing forum', $data['online_userlist']);
		$this->assertStringNotContainsString('Registered users', $data['online_userlist']);
	}

	public function test_scope_hash_requires_authenticated_session()
	{
		$this->user->data['user_id'] = ANONYMOUS;
		$this->user->data['user_form_salt'] = '';

		$this->assertSame('', \rxu\liveboardupdate\blocks\online_block::get_scope_hash('forum', 5, $this->user));
		$this->assertFalse(\rxu\liveboardupdate\blocks\online_block::is_valid_scope_hash('', 'forum', 5, $this->user));

		$this->request_vars = [
			'item'		=> 'forum',
			'item_id'	=> 5,
			'hash'		=> '',
		];
		$data = $this->get_block()->get_data([]);

		$this->assertStringNotContainsString('session_forum_id =', $this->queries[0]);
		$this->assertStringContainsString('Registered users', $data['online_userlist']);
	}

	public function test_get_data_hides_userlist_without_viewonline_permission()
	{
		$auth = $this->createMock(\phpbb\auth\auth::class);
		$auth->method('acl_gets')
			->willReturn(false);
		$this->auth = $auth;
		global $auth;
		$auth = $this->auth;

		$block = $this->get_block();
		$data = $block->get_data([]);

		$this->assertNotEmpty($data['total_online']);
		$this->assertSame('', $data['online_userlist']);
		$this->assertCount(1, $this->queries);
		$this->assertStringNotContainsString('memberlist.php?mode=viewprofile', json_encode($data));
	}

	protected function configure_online_user_database()
	{
		global $db;

		$session_result = new \stdClass();
		$users_result = new \stdClass();
		$session_row = [
			'session_user_id'	=> 2,
			'session_ip'		=> '127.0.0.1',
			'session_viewonline'	=> 1,
		];
		$user_row = [
			'username'				=> 'admin',
			'username_clean'		=> 'admin',
			'user_id'				=> 2,
			'user_type'				=> USER_NORMAL,
			'user_allow_viewonline'	=> 1,
			'user_colour'			=> '',
		];

		$results = [$session_result, $users_result];
		$session_fetched = false;

		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')
			->willReturnCallback(function ($sql) use (&$results)
			{
				return array_shift($results);
			});
		$db->method('sql_fetchrow')
			->willReturnCallback(function ($result) use ($session_result, $session_row, &$session_fetched)
			{
				if ($result !== $session_result || $session_fetched)
				{
					return false;
				}

				$session_fetched = true;

				return $session_row;
			});
		$db->method('sql_fetchrowset')
			->willReturnCallback(function ($result) use ($users_result, $user_row)
			{
				return ($result === $users_result) ? [$user_row] : [];
			});
		$db->method('sql_build_query')
			->willReturn('SELECT 1');
		$db->method('sql_in_set')
			->willReturn('u.user_id IN (2)');
		$db->method('sql_freeresult')
			->willReturn(null);
	}

	public function test_get_data_omits_profile_links_without_u_viewprofile()
	{
		global $auth;

		$this->configure_online_user_database();

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$auth->method('acl_gets')
			->willReturn(true);
		$auth->method('acl_get')
			->willReturnMap([
				['u_viewprofile', false],
				['u_viewonline', true],
			]);
		$this->user->data = [
			'user_id'	=> 3,
		];

		$block = $this->get_block();
		$data = $block->get_data([]);

		$this->assertStringContainsString('admin', $data['online_userlist']);
		$this->assertStringNotContainsString('memberlist.php?mode=viewprofile', $data['online_userlist']);
		$this->assertStringNotContainsString('<a ', $data['online_userlist']);
		$this->assertSame(
			'Registered users <span class="username">admin</span>',
			$data['online_userlist']
		);
	}
}
