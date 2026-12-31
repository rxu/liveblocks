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

class pm_block_test extends \phpbb_test_case
{
	protected function get_block(array $config = [], array $user_data = [], array $acl = [])
	{
		$user = $this->createMock(\phpbb\user::class);
		$user->data = $user_data;

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$auth->method('acl_get')
			->willReturnCallback(function ($option) use ($acl)
			{
				return !empty($acl[$option]);
			});

		return new \rxu\liveboardupdate\blocks\pm_block(new \phpbb\config\config($config), $user, $auth);
	}

	public function test_get_name_and_title()
	{
		$block = $this->get_block();

		$this->assertSame('pm', $block->get_name());
		$this->assertSame('LIVEBOARDUPDATE_BLOCK_PM', $block->get_title());
	}

	public function is_available_data()
	{
		return [
			[['allow_privmsg' => 1], ['is_registered' => true], ['u_readpm' => true, 'u_sendpm' => false], true],
			[['allow_privmsg' => 1], ['is_registered' => true], ['u_readpm' => false, 'u_sendpm' => true], true],
			[['allow_privmsg' => 1], ['is_registered' => true], ['u_readpm' => false, 'u_sendpm' => false], false],
			[['allow_privmsg' => 0], ['is_registered' => true], ['u_readpm' => true, 'u_sendpm' => true], false],
			[['allow_privmsg' => 1], ['is_registered' => false], ['u_readpm' => true, 'u_sendpm' => true], false],
			[['allow_privmsg' => 1], ['is_registered' => 0], ['u_readpm' => true, 'u_sendpm' => true], false],
		];
	}

	/**
	 * @dataProvider is_available_data
	 */
	public function test_is_available(array $config, array $user_data, array $acl, $expected)
	{
		$block = $this->get_block($config, $user_data, $acl);

		$this->assertSame($expected, $block->is_available());
	}

	public function get_data_data()
	{
		return [
			[['user_unread_privmsg' => 0], 0],
			[['user_unread_privmsg' => 7], 7],
			[['user_unread_privmsg' => '12'], 12],
		];
	}

	/**
	 * @dataProvider get_data_data
	 */
	public function test_get_data(array $user_data, $expected)
	{
		$block = $this->get_block([], $user_data);

		$this->assertSame(['unread_count' => $expected], $block->get_data([]));
	}
}
