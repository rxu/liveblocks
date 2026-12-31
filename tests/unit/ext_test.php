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

class ext_test extends \phpbb_test_case
{
	protected function create_ext()
	{
		return new \rxu\liveblocks\ext(
			$this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class),
			$this->createMock(\phpbb\finder::class),
			$this->createMock(\phpbb\db\migrator::class),
			'rxu/liveblocks',
			''
		);
	}

	public function test_is_enableable_on_supported_phpbb_branch()
	{
		$this->assertTrue(phpbb_version_compare(PHPBB_VERSION, '3.3.0', '>='));
		$this->assertTrue(phpbb_version_compare(PHPBB_VERSION, '4.0.0-dev', '<'));
		$this->assertTrue($this->create_ext()->is_enableable());
	}
}
