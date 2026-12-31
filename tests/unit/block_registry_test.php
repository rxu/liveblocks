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

class block_registry_test extends \phpbb_test_case
{
	protected function create_block($name)
	{
		$block = $this->createMock(\rxu\liveboardupdate\blocks\live_block_interface::class);
		$block->method('get_name')
			->willReturn($name);

		return $block;
	}

	protected function create_registry(array $blocks)
	{
		$container = $this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class);
		$services = [];

		foreach ($blocks as $index => $block)
		{
			$service_id = 'rxu.liveboardupdate.block.test' . $index;
			$services[$service_id] = $block;
		}

		$container->method('get')
			->willReturnCallback(function ($service_id) use ($services)
			{
				return $services[$service_id];
			});

		$collection = new \phpbb\di\service_collection($container);

		foreach (array_keys($services) as $service_id)
		{
			$collection->add($service_id);
		}

		return new \rxu\liveboardupdate\core\block_registry($collection);
	}

	public function test_get_blocks_indexes_by_name()
	{
		$notifications = $this->create_block('notifications');
		$pm = $this->create_block('pm');
		$online = $this->create_block('online');

		$registry = $this->create_registry([$notifications, $pm, $online]);
		$blocks = $registry->get_blocks();

		$this->assertSame([
			'notifications'	=> $notifications,
			'pm'			=> $pm,
			'online'		=> $online,
		], $blocks);
	}

	public function test_get_block_returns_registered_block()
	{
		$pm = $this->create_block('pm');
		$registry = $this->create_registry([$this->create_block('notifications'), $pm]);

		$this->assertSame($pm, $registry->get_block('pm'));
		$this->assertNull($registry->get_block('missing'));
	}

	public function test_get_blocks_does_not_duplicate_same_name()
	{
		$first = $this->create_block('pm');
		$second = $this->create_block('pm');

		$registry = $this->create_registry([$first, $second]);

		$this->assertSame(['pm' => $second], $registry->get_blocks());
	}

	public function test_get_blocks_caches_collection()
	{
		$container = $this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class);
		$block = $this->create_block('pm');

		$container->expects($this->once())
			->method('get')
			->with('rxu.liveboardupdate.block.test0')
			->willReturn($block);

		$collection = new \phpbb\di\service_collection($container);
		$collection->add('rxu.liveboardupdate.block.test0');

		$registry = new \rxu\liveboardupdate\core\block_registry($collection);

		$this->assertSame(['pm' => $block], $registry->get_blocks());
		$this->assertSame($block, $registry->get_block('pm'));
		$this->assertSame(['pm' => $block], $registry->get_blocks());
	}

	public function test_get_block_with_empty_registry()
	{
		$registry = $this->create_registry([]);

		$this->assertSame([], $registry->get_blocks());
		$this->assertNull($registry->get_block('pm'));
	}
}
