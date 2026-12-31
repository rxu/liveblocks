<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\event;

use rxu\liveblocks\blocks\online_block;
use rxu\liveblocks\core\block_registry;
use rxu\liveblocks\core\session_token;
use rxu\liveblocks\core\settings;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	/** @var block_registry */
	protected $registry;

	/** @var settings */
	protected $settings;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\controller\helper */
	protected $controller_helper;

	/**
	 * Constructor.
	 *
	 * @param block_registry            $registry
	 * @param settings                  $settings
	 * @param \phpbb\template\template  $template
	 * @param \phpbb\user               $user
	 * @param \phpbb\controller\helper  $controller_helper
	 */
	public function __construct(block_registry $registry, settings $settings, \phpbb\template\template $template, \phpbb\user $user, \phpbb\controller\helper $controller_helper)
	{
		$this->registry = $registry;
		$this->settings = $settings;
		$this->template = $template;
		$this->user = $user;
		$this->controller_helper = $controller_helper;
	}

	/**
	 * {@inheritdoc}
	 */
	public static function getSubscribedEvents()
	{
		return [
			'core.page_header_after'	=> 'page_header_after',
		];
	}

	/**
	 * Build the live update client configuration.
	 *
	 * @param \phpbb\event\data $event Event object
	 * @return void
	 */
	public function page_header_after($event)
	{
		if (!empty($this->user->data['is_bot']))
		{
			return;
		}

		$client_blocks = [];

		foreach ($this->registry->get_blocks() as $name => $block)
		{
			if (!$this->settings->is_enabled($name) || !$block->is_available())
			{
				continue;
			}

			$online_item_id = 0;
			$online_scope_hash = '';

			if ($name === 'online')
			{
				// Core scopes the online list to an item (e.g. the current forum
				// on viewforum.php/viewtopic.php) when item_id > 0.
				$online_item_id = max(0, (int) $event['item_id']);

				if ($online_item_id > 0)
				{
					if ($event['item'] !== online_block::SCOPE_ITEM_FORUM)
					{
						continue;
					}

					$online_scope_hash = online_block::get_scope_hash(online_block::SCOPE_ITEM_FORUM, $online_item_id, $this->user);
					if ($online_scope_hash === '')
					{
						continue;
					}
				}

				if (empty($event['display_online_list']) || !$this->wrap_online_vars())
				{
					continue;
				}
			}

			$block_config = [
				'name'		=> $name,
				'url'		=> $this->controller_helper->route('rxu_liveblocks_live', ['block' => $name]),
				'interval'	=> $this->settings->get_interval($name),
			];

			if ($online_item_id > 0)
			{
				$block_config['params'] = [
					'item'		=> online_block::SCOPE_ITEM_FORUM,
					'item_id'	=> $online_item_id,
					'hash'		=> $online_scope_hash,
				];
			}

			$client_blocks[] = $block_config;
		}

		if (empty($client_blocks))
		{
			return;
		}

		$this->template->assign_vars([
			'S_LIVEBLOCKS'			=> true,
			'LIVEBLOCKS_CONFIG'	=> json_encode(
				[
					'session'	=> [
						'user_id'	=> (int) $this->user->data['user_id'],
						'hash'		=> session_token::generate($this->user),
					],
					'blocks'	=> $client_blocks,
				],
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			),
		]);
	}

	/**
	 * Wrap online list template variables so the client can update only their content.
	 *
	 * @return bool Whether at least one online variable was wrapped
	 */
	protected function wrap_online_vars()
	{
		$wrapped = false;

		$total_users_online = $this->template->retrieve_var('TOTAL_USERS_ONLINE');
		if (!empty($total_users_online))
		{
			$this->template->assign_var('TOTAL_USERS_ONLINE', '<span data-liveblocks="total_online">' . $total_users_online . '</span>');
			$wrapped = true;
		}

		// Core templates only output LOGGED_IN_USER_LIST when U_VIEWONLINE is set,
		// i.e. the user may view online users.
		if (!empty($this->template->retrieve_var('U_VIEWONLINE')))
		{
			$logged_in_user_list = $this->template->retrieve_var('LOGGED_IN_USER_LIST');
			if (!empty($logged_in_user_list))
			{
				$this->template->assign_var('LOGGED_IN_USER_LIST', '<span data-liveblocks="online_userlist">' . $logged_in_user_list . '</span>');
				$wrapped = true;
			}
		}

		return $wrapped;
	}
}
