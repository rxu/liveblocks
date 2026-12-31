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

class listener_test extends \phpbb_test_case
{
	/** @var \rxu\liveblocks\core\block_registry|\PHPUnit\Framework\MockObject\MockObject */
	protected $registry;

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \rxu\liveblocks\core\settings */
	protected $settings;

	/** @var \phpbb\template\template|\PHPUnit\Framework\MockObject\MockObject */
	protected $template;

	/** @var \phpbb\user|\PHPUnit\Framework\MockObject\MockObject */
	protected $user;

	/** @var \phpbb\controller\helper|\PHPUnit\Framework\MockObject\MockObject */
	protected $controller_helper;

	protected function setUp(): void
	{
		parent::setUp();

		$this->config = new \phpbb\config\config([
			'liveblocks_notifications_enabled'	=> 1,
			'liveblocks_notifications_interval'	=> 15,
			'liveblocks_pm_enabled'				=> 1,
			'liveblocks_pm_interval'				=> 30,
			'liveblocks_online_enabled'			=> 1,
			'liveblocks_online_interval'			=> 60,
		]);

		$this->registry = $this->createMock(\rxu\liveblocks\core\block_registry::class);
		$this->settings = new \rxu\liveblocks\core\settings($this->config);
		$this->template = $this->createMock(\phpbb\template\template::class);
		$this->user = $this->createMock(\phpbb\user::class);
		$this->user->data = [
			'is_bot'			=> false,
			'user_id'			=> 2,
			'user_form_salt'	=> 'test_form_salt',
		];
		$this->user->session_id = 'test_session';
		$this->controller_helper = $this->createMock(\phpbb\controller\helper::class);
	}

	protected function create_listener()
	{
		return new \rxu\liveblocks\event\listener(
			$this->registry,
			$this->settings,
			$this->template,
			$this->user,
			$this->controller_helper
		);
	}

	protected function create_block($name, $available = true)
	{
		$block = $this->createMock(\rxu\liveblocks\blocks\live_block_interface::class);
		$block->method('get_name')
			->willReturn($name);
		$block->method('is_available')
			->willReturn($available);

		return $block;
	}

	protected function expected_session()
	{
		return [
			'user_id'	=> (int) $this->user->data['user_id'],
			'hash'		=> \rxu\liveblocks\core\session_token::generate($this->user),
		];
	}

	protected function mock_routes(array $urls)
	{
		$this->controller_helper->method('route')
			->willReturnCallback(function ($route_name, array $params = []) use ($urls)
			{
				$this->assertSame('rxu_liveblocks_live', $route_name);

				return isset($urls[$params['block']]) ? $urls[$params['block']] : '/live/' . $params['block'];
			});
	}

	public function test_get_subscribed_events()
	{
		$this->assertSame([
			'core.page_header_after'	=> 'page_header_after',
		], \rxu\liveblocks\event\listener::getSubscribedEvents());
	}

	public function test_bot_does_not_get_live_config()
	{
		$this->user->data['is_bot'] = true;
		$this->registry->expects($this->never())
			->method('get_blocks');
		$this->template->expects($this->never())
			->method('assign_vars');

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
		]);

		$this->create_listener()->page_header_after($event);
	}

	public function test_assigns_config_for_available_blocks()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'notifications'	=> $this->create_block('notifications'),
				'pm'			=> $this->create_block('pm'),
			]);
		$this->mock_routes([
			'notifications'	=> '/live/notifications',
			'pm'			=> '/live/pm',
		]);

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$this->create_listener()->page_header_after(new \phpbb\event\data([]));

		$this->assertTrue($template_vars['S_LIVEBLOCKS']);
		$this->assertSame([
			'session'	=> $this->expected_session(),
			'blocks'	=> [
				[
					'name'		=> 'notifications',
					'url'		=> '/live/notifications',
					'interval'	=> 15,
				],
				[
					'name'		=> 'pm',
					'url'		=> '/live/pm',
					'interval'	=> 30,
				],
			],
		], json_decode($template_vars['LIVEBLOCKS_CONFIG'], true));
	}

	public function test_skips_disabled_and_unavailable_blocks()
	{
		$this->config['liveblocks_notifications_enabled'] = 0;
		$this->registry->method('get_blocks')
			->willReturn([
				'notifications'	=> $this->create_block('notifications', true),
				'pm'			=> $this->create_block('pm', false),
			]);
		$this->template->expects($this->never())
			->method('assign_vars');

		$this->create_listener()->page_header_after(new \phpbb\event\data([]));
	}

	public function test_custom_block_uses_default_enabled_and_interval()
	{
		$disabled = $this->create_block('disabled');

		$this->registry->method('get_blocks')
			->willReturn([
				'custom'	=> $this->create_block('custom'),
				'disabled'	=> $disabled,
			]);
		$this->config['liveblocks_disabled_enabled'] = 0;
		$this->mock_routes(['custom' => '/live/custom']);

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$this->create_listener()->page_header_after(new \phpbb\event\data([]));

		$this->assertSame([
			'session'	=> $this->expected_session(),
			'blocks'	=> [
				[
					'name'		=> 'custom',
					'url'		=> '/live/custom',
					'interval'	=> 60,
				],
			],
		], json_decode($template_vars['LIVEBLOCKS_CONFIG'], true));
	}

	public function test_json_config_escapes_special_characters()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'notifications'	=> $this->create_block('notifications'),
			]);
		$this->mock_routes(['notifications' => '/live/a&b"c\'d<>']);

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$this->create_listener()->page_header_after(new \phpbb\event\data([]));

		$raw = $template_vars['LIVEBLOCKS_CONFIG'];
		$this->assertStringNotContainsString('<', $raw);
		$this->assertStringNotContainsString('>', $raw);
		$this->assertStringNotContainsString('&', $raw);
		$this->assertStringNotContainsString("'", $raw);
		$this->assertStringContainsString('\u003C', $raw);
		$this->assertStringContainsString('\u003E', $raw);
		$this->assertStringContainsString('\u0026', $raw);
		$this->assertStringContainsString('\u0027', $raw);
		$this->assertStringContainsString('\u0022', $raw);
	}

	public function test_online_block_wraps_template_variables_without_item_params()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'		=> $this->create_block('online'),
				'notifications'	=> $this->create_block('notifications'),
			]);
		$this->mock_routes([
			'online'		=> '/live/online',
			'notifications'	=> '/live/notifications',
		]);

		$this->template->method('retrieve_var')
			->willReturnMap([
				['TOTAL_USERS_ONLINE', 'Total users online'],
				['LOGGED_IN_USER_LIST', 'Users online'],
				['U_VIEWONLINE', 'viewonline.php'],
			]);

		$assigned_vars = [];
		$this->template->expects($this->exactly(2))
			->method('assign_var')
			->willReturnCallback(function ($name, $value) use (&$assigned_vars)
			{
				$assigned_vars[$name] = $value;
			});

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
			'item'					=> 'topic',
			'item_id'				=> -3,
		]);

		$this->create_listener()->page_header_after($event);

		$this->assertSame([
			'TOTAL_USERS_ONLINE'	=> '<span data-liveblocks="total_online">Total users online</span>',
			'LOGGED_IN_USER_LIST'	=> '<span data-liveblocks="online_userlist">Users online</span>',
		], $assigned_vars);

		$config = json_decode($template_vars['LIVEBLOCKS_CONFIG'], true);
		$this->assertSame($this->expected_session(), $config['session']);
		$this->assertSame([
			[
				'name'		=> 'online',
				'url'		=> '/live/online',
				'interval'	=> 60,
			],
			[
				'name'		=> 'notifications',
				'url'		=> '/live/notifications',
				'interval'	=> 15,
			],
		], $config['blocks']);
	}

	public function test_online_block_wraps_template_variables_with_signed_scope()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'		=> $this->create_block('online'),
				'notifications'	=> $this->create_block('notifications'),
			]);
		$this->mock_routes([
			'online'		=> '/live/online',
			'notifications'	=> '/live/notifications',
		]);
		$this->template->method('retrieve_var')
			->willReturnMap([
				['TOTAL_USERS_ONLINE', 'Total users online'],
				['LOGGED_IN_USER_LIST', 'Users online'],
				['U_VIEWONLINE', 'viewonline.php'],
			]);

		$assigned_vars = [];
		$this->template->expects($this->exactly(2))
			->method('assign_var')
			->willReturnCallback(function ($name, $value) use (&$assigned_vars)
			{
				$assigned_vars[$name] = $value;
			});

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
			'item'					=> 'forum',
			'item_id'				=> 2,
		]);

		$this->create_listener()->page_header_after($event);

		$this->assertSame([
			'TOTAL_USERS_ONLINE'	=> '<span data-liveblocks="total_online">Total users online</span>',
			'LOGGED_IN_USER_LIST'	=> '<span data-liveblocks="online_userlist">Users online</span>',
		], $assigned_vars);

		$config = json_decode($template_vars['LIVEBLOCKS_CONFIG'], true);
		$this->assertSame($this->expected_session(), $config['session']);
		$online_config = $config['blocks'][0];
		$this->assertSame('online', $online_config['name']);
		$this->assertSame([
			'item'		=> 'forum',
			'item_id'	=> 2,
			'hash'		=> \rxu\liveblocks\blocks\online_block::get_scope_hash('forum', 2, $this->user),
		], $online_config['params']);
		$this->assertTrue(\rxu\liveblocks\blocks\online_block::is_valid_scope_hash($online_config['params']['hash'], 'forum', 2, $this->user));
	}

	public function test_online_block_is_skipped_for_guest_on_item_scoped_pages()
	{
		$this->user->data['user_id'] = ANONYMOUS;
		$this->user->data['user_form_salt'] = '';
		$this->registry->method('get_blocks')
			->willReturn([
				'online'	=> $this->create_block('online'),
			]);
		$this->template->expects($this->never())
			->method('retrieve_var');
		$this->template->expects($this->never())
			->method('assign_var');
		$this->template->expects($this->never())
			->method('assign_vars');

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
			'item'					=> 'forum',
			'item_id'				=> 2,
		]);

		$this->create_listener()->page_header_after($event);
	}

	public function test_online_block_is_skipped_for_unsupported_item_scope()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'	=> $this->create_block('online'),
			]);
		$this->template->expects($this->never())
			->method('retrieve_var');
		$this->template->expects($this->never())
			->method('assign_var');
		$this->template->expects($this->never())
			->method('assign_vars');

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
			'item'					=> 'user',
			'item_id'				=> 2,
		]);

		$this->create_listener()->page_header_after($event);
	}

	public function test_online_block_is_skipped_when_list_is_not_displayed()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'	=> $this->create_block('online'),
			]);
		$this->template->expects($this->never())
			->method('retrieve_var');
		$this->template->expects($this->never())
			->method('assign_var');
		$this->template->expects($this->never())
			->method('assign_vars');

		$event = new \phpbb\event\data([
			'display_online_list'	=> false,
		]);

		$this->create_listener()->page_header_after($event);
	}

	public function test_online_block_is_skipped_when_template_variables_are_empty()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'	=> $this->create_block('online'),
			]);
		$this->template->method('retrieve_var')
			->willReturn('');
		$this->template->expects($this->never())
			->method('assign_var');
		$this->template->expects($this->never())
			->method('assign_vars');

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
		]);

		$this->create_listener()->page_header_after($event);
	}

	public function test_online_block_is_omitted_while_other_blocks_stay()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'		=> $this->create_block('online'),
				'notifications'	=> $this->create_block('notifications'),
			]);
		$this->mock_routes([
			'online'		=> '/live/online',
			'notifications'	=> '/live/notifications',
		]);
		$this->template->method('retrieve_var')
			->willReturn('');
		$this->template->expects($this->never())
			->method('assign_var');

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
		]);

		$this->create_listener()->page_header_after($event);

		$config = json_decode($template_vars['LIVEBLOCKS_CONFIG'], true);
		$this->assertSame($this->expected_session(), $config['session']);
		$this->assertSame([
			[
				'name'		=> 'notifications',
				'url'		=> '/live/notifications',
				'interval'	=> 15,
			],
		], $config['blocks']);
	}

	public function test_online_block_wraps_only_total_without_viewonline_permission()
	{
		$this->registry->method('get_blocks')
			->willReturn([
				'online'	=> $this->create_block('online'),
			]);
		$this->mock_routes(['online' => '/live/online']);
		$this->template->method('retrieve_var')
			->willReturnMap([
				['TOTAL_USERS_ONLINE', 'Total users online'],
				['LOGGED_IN_USER_LIST', 'Users online'],
				['U_VIEWONLINE', ''],
			]);

		$assigned_vars = [];
		$this->template->expects($this->once())
			->method('assign_var')
			->willReturnCallback(function ($name, $value) use (&$assigned_vars)
			{
				$assigned_vars[$name] = $value;
			});

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
		]);

		$this->create_listener()->page_header_after($event);

		$this->assertSame([
			'TOTAL_USERS_ONLINE'	=> '<span data-liveblocks="total_online">Total users online</span>',
		], $assigned_vars);

		$config = json_decode($template_vars['LIVEBLOCKS_CONFIG'], true);
		$this->assertSame($this->expected_session(), $config['session']);
		$this->assertSame([
			[
				'name'		=> 'online',
				'url'		=> '/live/online',
				'interval'	=> 60,
			],
		], $config['blocks']);
	}

	public function test_guest_session_token_binds_guest_session()
	{
		$this->user->data['user_id'] = ANONYMOUS;
		$this->user->data['user_form_salt'] = '';
		$this->registry->method('get_blocks')
			->willReturn([
				'online'	=> $this->create_block('online'),
			]);
		$this->mock_routes(['online' => '/live/online']);
		$this->template->method('retrieve_var')
			->willReturnMap([
				['TOTAL_USERS_ONLINE', 'Total users online'],
			]);

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$template_vars)
			{
				$template_vars = $vars;
			});

		$event = new \phpbb\event\data([
			'display_online_list'	=> true,
		]);

		$this->create_listener()->page_header_after($event);

		$config = json_decode($template_vars['LIVEBLOCKS_CONFIG'], true);
		$this->assertSame(ANONYMOUS, $config['session']['user_id']);
		$this->assertNotEmpty($config['session']['hash']);
		$this->assertTrue(\rxu\liveblocks\core\session_token::is_valid(ANONYMOUS, $config['session']['hash'], $this->user));
	}
}
