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

class notifications_block_test extends \phpbb_test_case
{
	/** @var \phpbb\user|\PHPUnit\Framework\MockObject\MockObject */
	protected $user;

	/** @var \phpbb\template\template|\PHPUnit\Framework\MockObject\MockObject */
	protected $template;

	/** @var \phpbb\path_helper|\PHPUnit\Framework\MockObject\MockObject */
	protected $path_helper;

	/** @var \phpbb\notification\manager|\PHPUnit\Framework\MockObject\MockObject */
	protected $notification_manager;

	/** @var \phpbb\config\config */
	protected $config;

	protected function setUp(): void
	{
		parent::setUp();

		global $user, $phpbb_dispatcher, $phpbb_path_helper, $_SID, $_EXTRA_URL;

		$this->config = new \phpbb\config\config([
			'load_notifications'		=> 1,
			'allow_board_notifications'	=> 1,
		]);

		$this->user = $this->createMock(\phpbb\user::class);
		$this->user->data = [
			'user_id'		=> 2,
			'user_type'		=> USER_NORMAL,
			'user_form_salt'	=> 'test-salt',
		];
		$this->user->style = [
			'style_path'	=> 'my style',
		];
		$this->user->method('lang')
			->willReturnCallback(function ($key)
			{
				return ($key === 'MARK_ALL_READ') ? 'Mark all read' : $key;
			});

		$this->notification_manager = $this->createMock(\phpbb\notification\manager::class);
		$this->template = $this->createMock(\phpbb\template\template::class);
		$this->path_helper = $this->createMock(\phpbb\path_helper::class);
		$this->path_helper->method('get_web_root_path')
			->willReturn('./');

		$user = $this->user;
		$phpbb_dispatcher = new \phpbb_mock_event_dispatcher();
		$phpbb_path_helper = null;
		$_SID = '';
		$_EXTRA_URL = [];
	}

	protected function create_block(array $config = [])
	{
		return new \rxu\liveboardupdate\blocks\notifications_block(
			new \phpbb\config\config(array_merge([
				'load_notifications'		=> 1,
				'allow_board_notifications'	=> 1,
			], $config)),
			$this->user,
			$this->notification_manager,
			$this->template,
			$this->path_helper,
			'',
			'php'
		);
	}

	protected function create_notification(array $row)
	{
		return new class($row) {
			protected $row;

			public function __construct(array $row)
			{
				$this->row = $row;
			}

			public function prepare_for_display()
			{
				return $this->row;
			}
		};
	}

	public function test_get_name_and_title()
	{
		$block = $this->create_block();

		$this->assertSame('notifications', $block->get_name());
		$this->assertSame('LIVEBOARDUPDATE_BLOCK_NOTIFICATIONS', $block->get_title());
	}

	public function is_available_data()
	{
		return [
			[1, 1, 2, USER_NORMAL, true],
			[0, 1, 2, USER_NORMAL, false],
			[1, 0, 2, USER_NORMAL, false],
			[1, 1, ANONYMOUS, USER_NORMAL, false],
			[1, 1, 2, USER_IGNORE, false],
		];
	}

	/**
	 * @dataProvider is_available_data
	 */
	public function test_is_available($load_notifications, $allow_board_notifications, $user_id, $user_type, $expected)
	{
		$this->user->data['user_id'] = $user_id;
		$this->user->data['user_type'] = $user_type;

		$block = $this->create_block([
			'load_notifications'		=> $load_notifications,
			'allow_board_notifications'	=> $allow_board_notifications,
		]);

		$this->assertSame($expected, $block->is_available());
	}

	public function test_get_data_prepares_notifications_and_rebuilds_mark_read_url()
	{
		$rows = [
			[
				'NOTIFICATION_ID'	=> 11,
				'STYLING'			=> '',
				'AVATAR'			=> '',
				'FORMATTED_TITLE'	=> 'Post reply',
				'REFERENCE'			=> 'Topic',
				'FORUM'				=> 'Forum',
				'REASON'			=> '',
				'URL'				=> 'viewtopic.php?p=42#p42',
				'TIME'				=> 'now',
				'UNREAD'			=> true,
				'U_MARK_READ'		=> 'existing-mark-url',
			],
			[
				'NOTIFICATION_ID'	=> 12,
				'STYLING'			=> 'notification-disapproved',
				'AVATAR'			=> '',
				'FORMATTED_TITLE'	=> 'Post disapproved',
				'REFERENCE'			=> 'Topic',
				'FORUM'				=> '',
				'REASON'			=> 'Reason',
				'URL'				=> '',
				'TIME'				=> 'now',
				'UNREAD'			=> true,
				'U_MARK_READ'		=> 'core-ajax-url',
			],
			[
				'NOTIFICATION_ID'	=> 13,
				'STYLING'			=> '',
				'AVATAR'			=> '',
				'FORMATTED_TITLE'	=> 'Old notification',
				'REFERENCE'			=> '',
				'FORUM'				=> '',
				'REASON'			=> '',
				'URL'				=> '',
				'TIME'				=> 'now',
				'UNREAD'			=> false,
				'U_MARK_READ'		=> '',
			],
		];

		$notifications = array_map([$this, 'create_notification'], $rows);

		$this->notification_manager->expects($this->once())
			->method('load_notifications')
			->with('notification.method.board', [
				'all_unread'	=> true,
				'limit'			=> 5,
			])
			->willReturn([
				'notifications'	=> $notifications,
				'unread_count'	=> '2',
			]);

		$assigned = [];
		$this->template->expects($this->exactly(3))
			->method('assign_block_vars')
			->willReturnCallback(function ($block_name, $vars) use (&$assigned)
			{
				$this->assertSame('liveboardupdate_notifications', $block_name);
				$assigned[] = $vars;
			});

		$template_vars = [];
		$this->template->expects($this->once())
			->method('assign_var')
			->willReturnCallback(function ($name, $value) use (&$template_vars)
			{
				$template_vars[$name] = $value;
			});

		$display_args = null;
		$this->template->expects($this->once())
			->method('assign_display')
			->willReturnCallback(function ($handle, $template_var = '', $return_contents = false) use (&$display_args)
			{
				$display_args = [$handle, $template_var, $return_contents];

				return '<li>rendered notifications</li>';
			});

		$block = $this->create_block();
		$data = $block->get_data([
			'redirect'	=> 'viewtopic.php?f=2&t=3',
		]);

		$read_hash = substr(hash_hmac('sha256', 'mark_notification_read', 'test-salt'), 0, 16);
		$mark_all_hash = substr(hash_hmac('sha256', 'mark_all_notifications_read', 'test-salt'), 0, 16);

		$this->assertSame([
			'unread_count'		=> 2,
			'html'				=> '<li>rendered notifications</li>',
			'mark_all_url'		=> 'ucp.php?i=ucp_notifications&mode=notification_list&mark=all&token=' . $mark_all_hash,
			'mark_all_label'	=> 'Mark all read',
		], $data);

		$this->assertSame('./styles/my%20style/theme', $template_vars['T_THEME_PATH']);
		$this->assertSame(['@rxu_liveboardupdate/live/notifications.html', '', true], $display_args);
		$this->assertSame($rows[0], $assigned[0]);
		$this->assertSame('existing-mark-url', $assigned[0]['U_MARK_READ']);

		$expected_mark_read = 'index.php?mark_notification=12&amp;hash=' . $read_hash . '&amp;redirect=' . urlencode('viewtopic.php?f=2&t=3');
		$this->assertSame($expected_mark_read, $assigned[1]['U_MARK_READ']);
		$this->assertSame($rows[2], $assigned[2]);
	}

	public function test_get_data_uses_index_fallback_for_empty_redirect()
	{
		$row = [
			'NOTIFICATION_ID'	=> 21,
			'STYLING'			=> '',
			'AVATAR'			=> '',
			'FORMATTED_TITLE'	=> 'Title',
			'REFERENCE'			=> '',
			'FORUM'				=> '',
			'REASON'			=> '',
			'URL'				=> '',
			'TIME'				=> 'now',
			'UNREAD'			=> true,
			'U_MARK_READ'		=> 'core-ajax-url',
		];

		$this->notification_manager->expects($this->once())
			->method('load_notifications')
			->willReturn([
				'notifications'	=> [$this->create_notification($row)],
				'unread_count'	=> 1,
			]);

		$assigned = [];
		$this->template->expects($this->once())
			->method('assign_block_vars')
			->willReturnCallback(function ($block_name, $vars) use (&$assigned)
			{
				$assigned[] = $vars;
			});
		$this->template->method('assign_var')
			->willReturn(null);
		$this->template->method('assign_display')
			->willReturn('<li>rendered</li>');

		$block = $this->create_block();
		$data = $block->get_data(['redirect' => '']);

		$read_hash = substr(hash_hmac('sha256', 'mark_notification_read', 'test-salt'), 0, 16);
		$expected_mark_read = 'index.php?mark_notification=21&amp;hash=' . $read_hash . '&amp;redirect=index.php';

		$this->assertSame($expected_mark_read, $assigned[0]['U_MARK_READ']);
		$this->assertSame(1, $data['unread_count']);
		$this->assertSame('Mark all read', $data['mark_all_label']);
	}
}
