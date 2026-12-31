<?php
/**
 *
 * Live Board Update extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveboardupdate\acp;

class main_module
{
	public $u_action;
	public $tpl_name;
	public $page_title;

	public function main($id, $mode)
	{
		global $phpbb_container, $language, $template, $request;

		/** @var \rxu\liveboardupdate\core\block_registry $registry */
		$registry = $phpbb_container->get('rxu.liveboardupdate.block_registry');

		/** @var \rxu\liveboardupdate\core\settings $settings */
		$settings = $phpbb_container->get('rxu.liveboardupdate.settings');

		$language->add_lang('info_acp_liveboardupdate', 'rxu/liveboardupdate');
		$language->add_lang('common', 'rxu/liveboardupdate');

		$this->tpl_name = 'acp_liveboardupdate';
		$this->page_title = 'ACP_LIVEBOARDUPDATE_SETTINGS';

		$blocks = $registry->get_blocks();
		$display_vars = [
			'title'	=> 'ACP_LIVEBOARDUPDATE_SETTINGS',
			'vars'	=> [],
		];
		$defaults = [];

		$min_interval = \rxu\liveboardupdate\core\settings::MIN_INTERVAL;
		$max_interval = \rxu\liveboardupdate\core\settings::MAX_INTERVAL;

		foreach ($blocks as $name => $block)
		{
			$enabled_key = $settings->get_config_key($name, 'enabled');
			$interval_key = $settings->get_config_key($name, 'interval');

			$defaults[$enabled_key] = $settings->is_enabled($name) ? 1 : 0;
			$defaults[$interval_key] = $settings->get_interval($name);

			$display_vars['vars']['legend_' . $name] = $block->get_title();
			$display_vars['vars'][$enabled_key] = [
				'lang'		=> 'ACP_LIVEBOARDUPDATE_ENABLED',
				'validate'	=> 'bool',
				'type'		=> 'radio:yes_no',
				'explain'	=> false,
			];
			$display_vars['vars'][$interval_key] = [
				'lang'		=> 'ACP_LIVEBOARDUPDATE_INTERVAL',
				'validate'	=> 'int:' . $min_interval . ':' . $max_interval,
				'type'		=> 'number:' . $min_interval . ':' . $max_interval,
				'explain'	=> true,
				'append'	=> ' ' . $language->lang('SECONDS'),
			];
		}

		add_form_key('liveboardupdate_config');

		$submit = $request->is_set_post('submit');
		$cfg_array = $request->is_set('config') ? $request->variable('config', ['' => ''], true) : $defaults;
		$error = [];

		validate_config_vars($display_vars['vars'], $cfg_array, $error);

		if ($submit && !check_form_key('liveboardupdate_config'))
		{
			$error[] = $language->lang('FORM_INVALID');
		}

		$new_config = $defaults;

		foreach ($display_vars['vars'] as $config_name => $vars)
		{
			if (is_array($vars) && isset($cfg_array[$config_name]))
			{
				$new_config[$config_name] = $cfg_array[$config_name];
			}
		}

		if (count($error))
		{
			$template->assign_vars([
				'S_ERROR'	=> true,
				'ERROR_MSG'	=> implode('<br />', $error),
			]);
			$submit = false;
		}

		if ($submit)
		{
			foreach ($blocks as $name => $block)
			{
				$enabled_key = $settings->get_config_key($name, 'enabled');
				$interval_key = $settings->get_config_key($name, 'interval');

				$settings->save(
					$name,
					!empty($new_config[$enabled_key]),
					(int) $new_config[$interval_key]
				);
			}

			trigger_error($language->lang('CONFIG_UPDATED') . adm_back_link($this->u_action));
		}

		$first_legend = true;

		foreach ($display_vars['vars'] as $config_key => $vars)
		{
			if (strpos($config_key, 'legend_') === 0)
			{
				$template->assign_block_vars('options', [
					'S_LEGEND'		=> true,
					'S_FIRST_ROW'	=> $first_legend,
					'LEGEND'		=> $language->lang($vars),
				]);
				$first_legend = false;

				continue;
			}

			$type = explode(':', $vars['type']);
			$l_explain = '';

			if (!empty($vars['explain']))
			{
				$l_explain = $language->lang($vars['lang'] . '_EXPLAIN');
			}

			$content = build_cfg_template($type, $config_key, $new_config, $config_key, $vars);

			if (empty($content))
			{
				continue;
			}

			$template->assign_block_vars('options', [
				'KEY'			=> $config_key,
				'TITLE'			=> $language->lang($vars['lang']),
				'S_EXPLAIN'		=> !empty($vars['explain']),
				'TITLE_EXPLAIN'	=> $l_explain,
				'CONTENT'		=> $content,
			]);
		}
	}
}
