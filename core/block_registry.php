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

use rxu\liveboardupdate\blocks\live_block_interface;

class block_registry
{
	/** @var \phpbb\di\service_collection */
	protected $collection;

	/** @var array|null Blocks indexed by name */
	protected $blocks = null;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\di\service_collection $collection
	 */
	public function __construct(\phpbb\di\service_collection $collection)
	{
		$this->collection = $collection;
	}

	/**
	 * Get all registered blocks indexed by block name.
	 *
	 * @return array
	 */
	public function get_blocks()
	{
		if ($this->blocks === null)
		{
			$this->blocks = [];

			/** @var live_block_interface $block */
			foreach ($this->collection as $block)
			{
				$this->blocks[$block->get_name()] = $block;
			}
		}

		return $this->blocks;
	}

	/**
	 * Get a registered block by name.
	 *
	 * @param string $name Block name
	 * @return live_block_interface|null
	 */
	public function get_block($name)
	{
		$blocks = $this->get_blocks();

		return isset($blocks[$name]) ? $blocks[$name] : null;
	}
}
