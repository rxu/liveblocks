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

	protected function setUp(): void
	{
		parent::setUp();

		global $config, $db, $user, $auth, $phpbb_dispatcher;

		$this->queries = [];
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

		$user = $this->createMock(\phpbb\user::class);
		$user->method('__get')
			->willReturnCallback(function ($name) use ($lang)
			{
				return ($name === 'lang') ? $lang : null;
			});
		$user->method('lang')
			->willReturnCallback(function ($key)
			{
				$args = array_slice(func_get_args(), 1);

				return $key . ($args ? ':' . implode(',', $args) : '');
			});

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$phpbb_dispatcher = new \phpbb_mock_event_dispatcher();
	}

	public function test_get_name_and_title()
	{
		$block = new \rxu\liveboardupdate\blocks\online_block($this->config);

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
		$block = new \rxu\liveboardupdate\blocks\online_block(new \phpbb\config\config($config));

		$this->assertSame($expected, $block->is_available());
	}

	public function test_get_data_defaults()
	{
		$block = new \rxu\liveboardupdate\blocks\online_block($this->config);
		$data = $block->get_data([]);

		$this->assertArrayHasKey('total_online', $data);
		$this->assertArrayHasKey('online_userlist', $data);
		$this->assertStringContainsString('ONLINE_USERS_TOTAL', $data['total_online']);
		$this->assertStringContainsString('No online users', $data['online_userlist']);
		$this->assertStringContainsString('Registered users', $data['online_userlist']);
		$this->assertStringNotContainsString('session_topic_id', $this->queries[0]);
	}

	public function test_get_data_with_item_filter()
	{
		$block = new \rxu\liveboardupdate\blocks\online_block($this->config);
		$data = $block->get_data(['item' => 'topic', 'item_id' => 5]);

		$this->assertStringContainsString('session_topic_id = 5', $this->queries[0]);
		$this->assertStringContainsString('Browsing topic', $data['online_userlist']);
		$this->assertStringContainsString('No online users', $data['online_userlist']);
	}
}
