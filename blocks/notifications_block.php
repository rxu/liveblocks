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

class notifications_block implements live_block_interface
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\notification\manager */
	protected $notification_manager;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\path_helper */
	protected $path_helper;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor.
	 *
	 * @param \phpbb\config\config             $config
	 * @param \phpbb\user                      $user
	 * @param \phpbb\notification\manager      $notification_manager
	 * @param \phpbb\template\template         $template
	 * @param \phpbb\path_helper               $path_helper
	 * @param string                           $phpbb_root_path
	 * @param string                           $php_ext
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\user $user, \phpbb\notification\manager $notification_manager, \phpbb\template\template $template, \phpbb\path_helper $path_helper, $phpbb_root_path, $php_ext)
	{
		$this->config = $config;
		$this->user = $user;
		$this->notification_manager = $notification_manager;
		$this->template = $template;
		$this->path_helper = $path_helper;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name()
	{
		return 'notifications';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_title()
	{
		return 'LIVEBOARDUPDATE_BLOCK_NOTIFICATIONS';
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available()
	{
		return $this->config['load_notifications'] && $this->config['allow_board_notifications'] && $this->user->data['user_id'] != ANONYMOUS && $this->user->data['user_type'] != USER_IGNORE;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_data(array $params)
	{
		$notifications = $this->notification_manager->load_notifications('notification.method.board', [
			'all_unread'	=> true,
			'limit'			=> 5,
		]);

		$redirect = !empty($params['redirect']) ? (string) $params['redirect'] : 'index.' . $this->php_ext;

		foreach ($notifications['notifications'] as $notification)
		{
			$row = $notification->prepare_for_display();

			// Replace the AJAX request page used by the core for mark-read redirect
			// with the validated page the user is actually viewing.
			if (empty($row['URL']) && !empty($row['U_MARK_READ']))
			{
				$row['U_MARK_READ'] = append_sid(
					$this->phpbb_root_path . 'index.' . $this->php_ext,
					'mark_notification=' . (int) $row['NOTIFICATION_ID'] . '&amp;hash=' . generate_link_hash('mark_notification_read') . '&amp;redirect=' . urlencode($redirect)
				);
			}

			$this->template->assign_block_vars('liveboardupdate_notifications', $row);
		}

		$this->template->assign_var('T_THEME_PATH', $this->path_helper->get_web_root_path() . 'styles/' . rawurlencode($this->user->style['style_path']) . '/theme');

		$html = $this->template->assign_display('@rxu_liveboardupdate/live/notifications.html', '', true);
		$mark_hash = generate_link_hash('mark_all_notifications_read');

		return [
			'unread_count'		=> (int) $notifications['unread_count'],
			'html'				=> $html,
			'mark_all_url'		=> append_sid(
				$this->phpbb_root_path . 'ucp.' . $this->php_ext,
				'i=ucp_notifications&mode=notification_list&mark=all&token=' . $mark_hash,
				false
			),
			'mark_all_label'	=> $this->user->lang('MARK_ALL_READ'),
		];
	}
}
