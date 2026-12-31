<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\tests\functional;

/**
 * @group functional
 */
class liveblocks_acp_test extends \phpbb_functional_test_case
{
	static protected function setup_extensions()
	{
		return ['rxu/liveblocks'];
	}

	protected function tearDown(): void
	{
		$this->reset_extension_config();

		parent::tearDown();
	}

	protected function reset_extension_config()
	{
		$db = self::get_db();
		$defaults = [
			'liveblocks_notifications_enabled'	=> '1',
			'liveblocks_notifications_interval'	=> '30',
			'liveblocks_pm_enabled'				=> '1',
			'liveblocks_pm_interval'				=> '30',
			'liveblocks_online_enabled'			=> '1',
			'liveblocks_online_interval'			=> '60',
		];

		foreach ($defaults as $name => $value)
		{
			$db->sql_query('UPDATE ' . CONFIG_TABLE . "
				SET config_value = '" . $db->sql_escape($value) . "'
				WHERE config_name = '" . $db->sql_escape($name) . "'");
		}

		$this->purge_cache();
	}

	protected function get_config_value($name)
	{
		$db = self::get_db();
		$sql = 'SELECT config_value
			FROM ' . CONFIG_TABLE . "
			WHERE config_name = '" . $db->sql_escape($name) . "'";
		$result = $db->sql_query_limit($sql, 1);
		$value = $db->sql_fetchfield('config_value');
		$db->sql_freeresult($result);

		return $value;
	}

	protected function open_acp_page()
	{
		$this->login();
		$this->admin_login();
		$this->add_lang_ext('rxu/liveblocks', 'info_acp_liveblocks');
		$this->add_lang_ext('rxu/liveblocks', 'common');

		return self::request('GET', "adm/index.php?sid={$this->sid}&i=-rxu-liveblocks-acp-main_module&mode=config");
	}

	public function test_acp_page_renders_blocks()
	{
		$crawler = $this->open_acp_page();

		$this->assertStringContainsString($this->lang('ACP_LIVEBLOCKS_SETTINGS'), $crawler->filter('div.main h1')->text());
		$this->assertStringContainsString($this->lang('ACP_LIVEBLOCKS_EXPLAIN'), $crawler->filter('div.main > p')->text());

		$form_action = $crawler->filter('form#acp_liveblocks')->attr('action');
		$this->assertStringContainsString('i=-rxu-liveblocks-acp-main_module', $form_action);
		$this->assertStringContainsString('mode=config', $form_action);

		$legends = $crawler->filter('fieldset legend')->each(function ($node)
		{
			return $node->text();
		});
		$this->assertContains($this->lang('LIVEBLOCKS_BLOCK_NOTIFICATIONS'), $legends);
		$this->assertContains($this->lang('LIVEBLOCKS_BLOCK_PM'), $legends);
		$this->assertContains($this->lang('LIVEBLOCKS_BLOCK_ONLINE'), $legends);

		foreach (['notifications', 'pm', 'online'] as $name)
		{
			$this->assertSame(2, $crawler->filter('input[name="config[liveblocks_' . $name . '_enabled]"]')->count());
			$this->assertSame(1, $crawler->filter('input[name="config[liveblocks_' . $name . '_interval]"]')->count());
		}

		$notifications_interval = $crawler->filter('input[name="config[liveblocks_notifications_interval]"]');
		$this->assertSame('30', $notifications_interval->attr('value'));
		$this->assertSame('5', $notifications_interval->attr('min'));
		$this->assertSame('3600', $notifications_interval->attr('max'));

		$db = self::get_db();
		$sql = 'SELECT module_langname
			FROM ' . MODULES_TABLE . "
			WHERE module_mode = 'config'";
		$result = $db->sql_query_limit($sql, 1);
		$this->assertSame('ACP_LIVEBLOCKS_SETTINGS', $db->sql_fetchfield('module_langname'));
		$db->sql_freeresult($result);
	}

	public function test_acp_page_saves_settings()
	{
		$crawler = $this->open_acp_page();
		$form = $crawler->selectButton('Submit')->form();

		$form['config[liveblocks_notifications_enabled]']->select('0');
		$form['config[liveblocks_notifications_interval]']->setValue('45');
		$form['config[liveblocks_pm_enabled]']->select('1');
		$form['config[liveblocks_pm_interval]']->setValue('5');
		$form['config[liveblocks_online_enabled]']->select('1');
		$form['config[liveblocks_online_interval]']->setValue('3600');

		$crawler = self::submit($form);

		$this->assertStringContainsString($this->lang('CONFIG_UPDATED'), $crawler->filter('div.successbox > p')->text());
		$this->assertSame('0', $this->get_config_value('liveblocks_notifications_enabled'));
		$this->assertSame('45', $this->get_config_value('liveblocks_notifications_interval'));
		$this->assertSame('1', $this->get_config_value('liveblocks_pm_enabled'));
		$this->assertSame('5', $this->get_config_value('liveblocks_pm_interval'));
		$this->assertSame('1', $this->get_config_value('liveblocks_online_enabled'));
		$this->assertSame('3600', $this->get_config_value('liveblocks_online_interval'));
	}

	public function test_acp_page_rejects_out_of_range_interval()
	{
		$crawler = $this->open_acp_page();
		$form = $crawler->selectButton('Submit')->form();
		$form['config[liveblocks_notifications_interval]']->setValue('99999');

		$crawler = self::submit($form);

		$this->assertSame(1, $crawler->filter('div.errorbox')->count());
		$this->assertStringContainsString('3600', $crawler->filter('div.errorbox')->text());
		$this->assertSame('30', $this->get_config_value('liveblocks_notifications_interval'));
	}
}
