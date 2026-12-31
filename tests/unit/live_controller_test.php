<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\tests\unit;

class live_controller_test extends \phpbb_test_case
{
	/** @var \rxu\liveblocks\core\block_registry|\PHPUnit\Framework\MockObject\MockObject */
	protected $registry;

	/** @var \rxu\liveblocks\core\settings|\PHPUnit\Framework\MockObject\MockObject */
	protected $settings;

	/** @var \phpbb\user|\PHPUnit\Framework\MockObject\MockObject */
	protected $user;

	protected function setUp(): void
	{
		parent::setUp();

		global $config, $user, $request, $symfony_request;

		$config = new \phpbb\config\config([
			'force_server_vars'	=> 1,
			'server_protocol'	=> 'http://',
			'server_name'		=> 'example.test',
			'server_port'		=> 80,
			'script_path'		=> '/',
			'cookie_secure'		=> 0,
		]);
		$user = new \phpbb_mock_user();
		$request = new \phpbb_mock_request();
		$symfony_request = null;

		$this->registry = $this->createMock(\rxu\liveblocks\core\block_registry::class);
		$this->settings = $this->createMock(\rxu\liveblocks\core\settings::class);
		$this->user = $this->createMock(\phpbb\user::class);
		$this->user->data = [
			'user_id'			=> 2,
			'user_form_salt'	=> 'test_form_salt',
		];
		$this->user->session_id = 'test_session';
	}

	protected function session_params($user_id = 2, $hash = null)
	{
		return [
			'session_user_id'	=> $user_id,
			'session_hash'		=> $hash === null ? \rxu\liveblocks\core\session_token::generate($this->user) : $hash,
		];
	}

	protected function set_board_url($scheme, $host, $port, $path, $cookie_secure = 0)
	{
		global $config;

		$config['server_protocol'] = $scheme . '://';
		$config['server_name'] = $host;
		$config['server_port'] = $port;
		$config['script_path'] = $path;
		$config['cookie_secure'] = $cookie_secure;
	}

	protected function create_controller($request, $block_registry = null, $settings = null)
	{
		return new class($block_registry ?: $this->registry, $settings ?: $this->settings, $request, $this->user) extends \rxu\liveblocks\controller\live_controller {
			public function get_local_redirect_for_test($page)
			{
				return $this->get_local_redirect($page);
			}
		};
	}

	protected function create_request($is_ajax, array $values = [])
	{
		$request = $this->createMock(\phpbb\request\request_interface::class);
		$request->method('is_ajax')
			->willReturn($is_ajax);
		$request->method('variable')
			->willReturnCallback(function ($var_name, $default) use ($values)
			{
				return array_key_exists($var_name, $values) ? $values[$var_name] : $default;
			});

		return $request;
	}

	protected function create_block(array $data = [], $available = true)
	{
		$block = $this->createMock(\rxu\liveblocks\blocks\live_block_interface::class);
		$block->method('is_available')
			->willReturn($available);
		$block->method('get_data')
			->willReturn($data);

		return $block;
	}

	public function test_live_rejects_non_ajax_request()
	{
		$request = $this->create_request(false);

		$this->registry->expects($this->never())
			->method('get_block');
		$this->user->expects($this->never())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('notifications');

		$this->assertSame(403, $response->getStatusCode());
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'notifications',
			'error'		=> 'ajax_only',
		], json_decode($response->getContent(), true));
		$this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
		$this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
		$this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
	}

	public function test_live_returns_not_found_for_unknown_block()
	{
		$request = $this->create_request(true);

		$this->registry->expects($this->once())
			->method('get_block')
			->with('missing')
			->willReturn(null);
		$this->settings->expects($this->never())
			->method('is_enabled');
		$this->user->expects($this->never())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('missing');

		$this->assertSame(404, $response->getStatusCode());
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'missing',
			'error'		=> 'not_found',
		], json_decode($response->getContent(), true));
	}

	public function test_live_returns_unavailable_for_disabled_block()
	{
		$request = $this->create_request(true);
		$block = $this->create_block();

		$this->registry->method('get_block')
			->with('pm')
			->willReturn($block);
		$this->settings->expects($this->once())
			->method('is_enabled')
			->with('pm')
			->willReturn(false);
		$block->expects($this->never())
			->method('is_available');
		$this->user->expects($this->never())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('pm');

		$this->assertSame(403, $response->getStatusCode());
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'pm',
			'error'		=> 'unavailable',
		], json_decode($response->getContent(), true));
	}

	public function test_live_returns_unavailable_for_unavailable_block()
	{
		$request = $this->create_request(true);
		$block = $this->create_block([], false);

		$this->registry->method('get_block')
			->with('notifications')
			->willReturn($block);
		$this->settings->expects($this->once())
			->method('is_enabled')
			->with('notifications')
			->willReturn(true);
		$block->expects($this->once())
			->method('is_available')
			->willReturn(false);
		$this->user->expects($this->never())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('notifications');

		$this->assertSame(403, $response->getStatusCode());
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'notifications',
			'error'		=> 'unavailable',
		], json_decode($response->getContent(), true));
	}

	public function test_live_returns_block_data_and_ignores_client_item_filter()
	{
		$this->set_board_url('http', 'example.test', 80, '/phpBB');

		$request = $this->create_request(true, array_merge($this->session_params(), [
			'page'		=> '/phpBB/viewtopic.php?f=2&amp;t=3',
			'item'		=> 'user',
			'item_id'	=> '2',
		]));
		$block_data = ['online_userlist' => 'users', 'total_online' => 'total'];
		$block = $this->createMock(\rxu\liveblocks\blocks\live_block_interface::class);

		$this->registry->method('get_block')
			->with('online')
			->willReturn($block);
		$this->settings->method('is_enabled')
			->with('online')
			->willReturn(true);
		$block->method('is_available')
			->willReturn(true);
		$block->expects($this->once())
			->method('get_data')
			->with([
				'redirect'	=> 'viewtopic.php?f=2&t=3',
			])
			->willReturn($block_data);
		$this->user->expects($this->once())
			->method('update_session_infos');

		$time_before = time();
		$controller = $this->create_controller($request);
		$response = $controller->live('online');
		$time_after = time();

		$this->assertSame(200, $response->getStatusCode());
		$content = json_decode($response->getContent(), true);
		$this->assertTrue($content['success']);
		$this->assertSame('online', $content['block']);
		$this->assertSame($block_data, $content['data']);
		$this->assertIsInt($content['time']);
		$this->assertGreaterThanOrEqual($time_before, $content['time']);
		$this->assertLessThanOrEqual($time_after, $content['time']);
		$this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
		$this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
		$this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
	}

	public function test_live_uses_defaults_for_missing_and_invalid_params()
	{
		$request = $this->create_request(true, array_merge($this->session_params(), [
			'page'		=> 'relative/page.php',
			'item'		=> 'INVALID-ITEM',
			'item_id'	=> '-5',
		]));
		$block = $this->createMock(\rxu\liveblocks\blocks\live_block_interface::class);

		$this->registry->method('get_block')
			->with('pm')
			->willReturn($block);
		$this->settings->method('is_enabled')
			->with('pm')
			->willReturn(true);
		$block->method('is_available')
			->willReturn(true);
		$block->expects($this->once())
			->method('get_data')
			->with([
				'redirect'	=> '',
			])
			->willReturn(['unread_count' => 0]);
		$this->user->expects($this->once())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('pm');

		$this->assertSame(200, $response->getStatusCode());
		$content = json_decode($response->getContent(), true);
		$this->assertSame(['unread_count' => 0], $content['data']);
	}

	public function session_mismatch_data()
	{
		return [
			'missing'			=> [[]],
			'user_id'			=> [['session_user_id' => 3]],
			'session_hash'		=> [['session_hash' => 'invalid']],
			'null_hash'			=> [['session_hash' => '']],
		];
	}

	/**
	 * @dataProvider session_mismatch_data
	 */
	public function test_live_rejects_mismatched_session_before_block_data(array $params)
	{
		$request = $this->create_request(true, $params);
		$block = $this->createBlockForSessionTest();

		$this->registry->method('get_block')
			->with('pm')
			->willReturn($block);
		$this->settings->method('is_enabled')
			->willReturn(true);
		$block->expects($this->never())
			->method('get_data');
		$this->user->expects($this->never())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('pm');

		$this->assertSame(403, $response->getStatusCode());
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'pm',
			'error'		=> 'session_mismatch',
		], json_decode($response->getContent(), true));
	}

	protected function createBlockForSessionTest()
	{
		$block = $this->createMock(\rxu\liveblocks\blocks\live_block_interface::class);
		$block->method('is_available')
			->willReturn(true);

		return $block;
	}

	public function test_live_rejects_other_users_session_hash()
	{
		$request = $this->create_request(true, $this->session_params(3));
		$block = $this->createBlockForSessionTest();

		$this->registry->method('get_block')
			->with('pm')
			->willReturn($block);
		$this->settings->method('is_enabled')
			->willReturn(true);
		$block->expects($this->never())
			->method('get_data');
		$this->user->expects($this->never())
			->method('update_session_infos');

		$controller = $this->create_controller($request);
		$response = $controller->live('pm');

		$this->assertSame(403, $response->getStatusCode());
		$this->assertSame([
			'success'	=> false,
			'block'		=> 'pm',
			'error'		=> 'session_mismatch',
		], json_decode($response->getContent(), true));
	}

	public function get_local_redirect_data()
	{
		return [
			['', ''],
			['/', ''],
			['/?f=2', ''],
			['viewtopic.php?f=2', ''],
			['/viewtopic.php', 'viewtopic.php'],
			['/viewtopic.php?f=2&t=3', 'viewtopic.php?f=2&t=3'],
			['/viewtopic.php?f=2&amp;t=3', 'viewtopic.php?f=2&t=3'],
			[' /viewtopic.php?t=1 ', 'viewtopic.php?t=1'],
			['/viewtopic.php?f=2&t=3#p5', 'viewtopic.php?f=2&t=3'],
			['http://example.test/viewtopic.php?f=2', 'viewtopic.php?f=2'],
			['HTTP://EXAMPLE.TEST/viewtopic.php', 'viewtopic.php'],
			['http://example.test:80/viewtopic.php', 'viewtopic.php'],
			['https://example.test/viewtopic.php', ''],
			['http://example.test:8080/viewtopic.php', ''],
			['http://evil.test/viewtopic.php', ''],
			['//example.test/viewtopic.php', ''],
			['http://user@example.test/viewtopic.php', ''],
			['http://user:pass@example.test/viewtopic.php', ''],
			['javascript:alert(1)', ''],
			['/../secret', ''],
			['/foo/../bar', ''],
			['/foo/..', ''],
			['/foo/%2e%2e/bar', ''],
			['/foo/%252e%252e/bar', ''],
			['/%252e%252e/outside', ''],
			['/foo/%252e%252e%252fbar', ''],
			['/foo;bar', ''],
			['/viewtopic.php?f=2;t=3', ''],
			['/viewtopic.php?f=2&t=3%3B', ''],
			['/viewtopic.php?f=2&#59;t=3', ''],
			['/viewtopic.php?f=2&t=3%0a', ''],
			['/viewtopic.php?f=2&t=3%0d%0aX-Test: injected', ''],
			['/foo//bar', ''],
			['/foo/%2f%2fbar', ''],
			['/foo%5cbar', ''],
			['/foo\\bar', ''],
			['/foo' . "\x00" . 'bar', ''],
			['/foo' . "\n" . 'bar', ''],
			['/foo' . "\r" . 'bar', ''],
			['/foo' . "\t" . 'bar', ''],
			['/foo%00bar', ''],
			['/foo%0abar', ''],
			['/foo%0d%0abar', ''],
			['/foo%7fbar', ''],
			['/index.php', 'index.php'],
			['/subdir/file.php?x=1', 'subdir/file.php?x=1'],
		];
	}

	/**
	 * @dataProvider get_local_redirect_data
	 */
	public function test_get_local_redirect_for_root_board($page, $expected)
	{
		$controller = $this->create_controller($this->create_request(true));

		$this->assertSame($expected, $controller->get_local_redirect_for_test($page));
	}

	public function test_get_local_redirect_for_board_in_subdirectory()
	{
		$this->set_board_url('http', 'example.test', 80, '/phpBB');
		$controller = $this->create_controller($this->create_request(true));

		$cases = [
			'/phpBB/viewtopic.php?t=1'		=> 'viewtopic.php?t=1',
			'/phpBB'						=> '',
			'/phpBB/'						=> '',
			'/phpBB-other/viewtopic.php'	=> '',
			'/viewtopic.php'				=> '',
			'/phpBB/subdir/'				=> 'subdir/',
			'/phpBB/../secret'				=> '',
			'/phpBB/../phpBB/index.php'		=> '',
			'/phpBB/%2e%2e/index.php'		=> '',
			'/phpBB/%252e%252e/index.php'	=> '',
			'/phpBB//index.php'				=> '',
		];

		foreach ($cases as $page => $expected)
		{
			$this->assertSame($expected, $controller->get_local_redirect_for_test($page), $page);
		}
	}

	public function test_get_local_redirect_for_https_board()
	{
		$this->set_board_url('https', 'example.test', 443, '/', 1);
		$controller = $this->create_controller($this->create_request(true));

		$this->assertSame('viewtopic.php?t=1', $controller->get_local_redirect_for_test('https://example.test:443/viewtopic.php?t=1'));
		$this->assertSame('viewtopic.php?t=1', $controller->get_local_redirect_for_test('https://example.test/viewtopic.php?t=1'));
		$this->assertSame('', $controller->get_local_redirect_for_test('http://example.test/viewtopic.php?t=1'));
		$this->assertSame('', $controller->get_local_redirect_for_test('https://example.test:8443/viewtopic.php?t=1'));
	}
}
