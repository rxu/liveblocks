<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks;

class ext extends \phpbb\extension\base
{
	/**
	 * Check whether the extension can be enabled.
	 *
	 * Requires phpBB 3.3.x: the online block relies on the 3.3 API.
	 *
	 * @return bool
	 */
	public function is_enableable()
	{
		return phpbb_version_compare(PHPBB_VERSION, '3.3.0', '>=') &&
			phpbb_version_compare(PHPBB_VERSION, '4.0.0-dev', '<');
	}
}
