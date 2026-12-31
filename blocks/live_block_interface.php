<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\blocks;

interface live_block_interface
{
	/**
	 * Unique block identifier used in the route, settings and client config.
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Language key for the block title.
	 *
	 * @return string
	 */
	public function get_title();

	/**
	 * Whether the block can be served for the current user and board configuration.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Return data to be sent to the client.
	 *
	 * @param array $params Request parameters normalized by the controller
	 * @return array
	 */
	public function get_data(array $params);
}
