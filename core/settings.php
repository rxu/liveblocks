<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\core;

class settings
{
	const MIN_INTERVAL = 5;
	const MAX_INTERVAL = 3600;
	const DEFAULT_INTERVAL = 60;

	/** @var \phpbb\config\config */
	protected $config;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\config\config $config
	 */
	public function __construct(\phpbb\config\config $config)
	{
		$this->config = $config;
	}

	/**
	 * Whether the block is enabled. Missing config keys default to enabled
	 * so custom blocks work without creating config entries beforehand.
	 *
	 * @param string $block_name Block name
	 * @return bool
	 */
	public function is_enabled($block_name)
	{
		$key = $this->get_config_key($block_name, 'enabled');

		if (!$this->config->offsetExists($key))
		{
			return true;
		}

		return (bool) $this->config[$key];
	}

	/**
	 * Get the block refresh interval in seconds.
	 *
	 * @param string $block_name Block name
	 * @return int
	 */
	public function get_interval($block_name)
	{
		$key = $this->get_config_key($block_name, 'interval');

		if (!$this->config->offsetExists($key))
		{
			return self::DEFAULT_INTERVAL;
		}

		return $this->sanitize_interval($this->config[$key]);
	}

	/**
	 * Clamp an interval to the allowed range.
	 *
	 * @param int $interval Interval in seconds
	 * @return int
	 */
	public function sanitize_interval($interval)
	{
		return min(self::MAX_INTERVAL, max(self::MIN_INTERVAL, (int) $interval));
	}

	/**
	 * Save block settings.
	 *
	 * @param string $block_name Block name
	 * @param bool   $enabled    Whether the block is enabled
	 * @param int    $interval   Interval in seconds
	 * @return void
	 */
	public function save($block_name, $enabled, $interval)
	{
		$this->config->set($this->get_config_key($block_name, 'enabled'), $enabled ? 1 : 0);
		$this->config->set($this->get_config_key($block_name, 'interval'), $this->sanitize_interval($interval));
	}

	/**
	 * Get a config key for a block setting.
	 *
	 * @param string $block_name Block name
	 * @param string $setting    Setting name (enabled|interval)
	 * @return string
	 */
	public function get_config_key($block_name, $setting)
	{
		return 'liveboardupdate_' . $block_name . '_' . $setting;
	}
}
