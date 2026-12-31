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

class settings_test extends \phpbb_test_case
{
	public function test_constants()
	{
		$this->assertSame(5, \rxu\liveblocks\core\settings::MIN_INTERVAL);
		$this->assertSame(3600, \rxu\liveblocks\core\settings::MAX_INTERVAL);
		$this->assertSame(60, \rxu\liveblocks\core\settings::DEFAULT_INTERVAL);
	}

	public function get_config_key_data()
	{
		return [
			['notifications', 'enabled', 'liveblocks_notifications_enabled'],
			['pm', 'interval', 'liveblocks_pm_interval'],
			['custom_block', 'enabled', 'liveblocks_custom_block_enabled'],
		];
	}

	/**
	 * @dataProvider get_config_key_data
	 */
	public function test_get_config_key($block_name, $setting, $expected)
	{
		$settings = new \rxu\liveblocks\core\settings(new \phpbb\config\config([]));

		$this->assertSame($expected, $settings->get_config_key($block_name, $setting));
	}

	public function is_enabled_data()
	{
		return [
			[null, true],
			[1, true],
			['1', true],
			[true, true],
			[0, false],
			['0', false],
			[false, false],
		];
	}

	/**
	 * @dataProvider is_enabled_data
	 */
	public function test_is_enabled($value, $expected)
	{
		$config = new \phpbb\config\config([]);

		if ($value !== null)
		{
			$config['liveblocks_pm_enabled'] = $value;
		}

		$settings = new \rxu\liveblocks\core\settings($config);

		$this->assertSame($expected, $settings->is_enabled('pm'));
	}

	public function get_interval_data()
	{
		return [
			[null, 60],
			[30, 30],
			['45', 45],
			[5, 5],
			[3600, 3600],
			[1, 5],
			[0, 5],
			[-10, 5],
			[3601, 3600],
			[99999, 3600],
			['abc', 5],
		];
	}

	/**
	 * @dataProvider get_interval_data
	 */
	public function test_get_interval($value, $expected)
	{
		$config = new \phpbb\config\config([]);

		if ($value !== null)
		{
			$config['liveblocks_pm_interval'] = $value;
		}

		$settings = new \rxu\liveblocks\core\settings($config);

		$this->assertSame($expected, $settings->get_interval('pm'));
	}

	public function sanitize_interval_data()
	{
		return [
			[5, 5],
			['10', 10],
			[3600, 3600],
			[4, 5],
			[0, 5],
			[-100, 5],
			[3601, 3600],
			[5000, 3600],
			['not-a-number', 5],
		];
	}

	/**
	 * @dataProvider sanitize_interval_data
	 */
	public function test_sanitize_interval($interval, $expected)
	{
		$settings = new \rxu\liveblocks\core\settings(new \phpbb\config\config([]));

		$this->assertSame($expected, $settings->sanitize_interval($interval));
	}

	public function test_save()
	{
		$config = new \phpbb\config\config([]);
		$settings = new \rxu\liveblocks\core\settings($config);

		$settings->save('notifications', true, 15);
		$settings->save('pm', false, 99999);
		$settings->save('online', 1, 1);

		$this->assertTrue($config->offsetExists('liveblocks_notifications_enabled'));
		$this->assertTrue($config->offsetExists('liveblocks_notifications_interval'));
		$this->assertSame(1, $config['liveblocks_notifications_enabled']);
		$this->assertSame(15, $config['liveblocks_notifications_interval']);
		$this->assertSame(0, $config['liveblocks_pm_enabled']);
		$this->assertSame(3600, $config['liveblocks_pm_interval']);
		$this->assertSame(1, $config['liveblocks_online_enabled']);
		$this->assertSame(5, $config['liveblocks_online_interval']);
	}
}
