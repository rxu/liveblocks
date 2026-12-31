<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\controller;

use rxu\liveblocks\core\block_registry;
use rxu\liveblocks\core\session_token;
use rxu\liveblocks\core\settings;
use Symfony\Component\HttpFoundation\JsonResponse;

class live_controller
{
	/** @var block_registry */
	protected $registry;

	/** @var settings */
	protected $settings;

	/** @var \phpbb\request\request_interface */
	protected $request;

	/** @var \phpbb\user */
	protected $user;

	/**
	 * Constructor.
	 *
	 * @param block_registry                     $registry
	 * @param settings                           $settings
	 * @param \phpbb\request\request_interface  $request
	 * @param \phpbb\user                        $user
	 */
	public function __construct(block_registry $registry, settings $settings, \phpbb\request\request_interface $request, \phpbb\user $user)
	{
		$this->registry = $registry;
		$this->settings = $settings;
		$this->request = $request;
		$this->user = $user;
	}

	/**
	 * Handle a live block request.
	 *
	 * @param string $block Block name
	 * @return JsonResponse
	 */
	public function live($block)
	{
		$block_name = (string) $block;

		if (!$this->request->is_ajax())
		{
			return $this->json_response([
				'success'	=> false,
				'block'		=> $block_name,
				'error'		=> 'ajax_only',
			], 403);
		}

		$live_block = $this->registry->get_block($block_name);

		if ($live_block === null)
		{
			return $this->json_response([
				'success'	=> false,
				'block'		=> $block_name,
				'error'		=> 'not_found',
			], 404);
		}

		if (!$this->settings->is_enabled($block_name) || !$live_block->is_available())
		{
			return $this->json_response([
				'success'	=> false,
				'block'		=> $block_name,
				'error'		=> 'unavailable',
			], 403);
		}

		$session_user_id = (int) $this->request->variable('session_user_id', 0);
		$session_hash = $this->request->variable('session_hash', '');

		if (!session_token::is_valid($session_user_id, $session_hash, $this->user))
		{
			return $this->json_response([
				'success'	=> false,
				'block'		=> $block_name,
				'error'		=> 'session_mismatch',
			], 403);
		}

		$params = [
			'redirect'	=> $this->get_local_redirect($this->request->variable('page', '')),
		];

		// Keep the session alive. Core skips updating session_page for AJAX requests.
		$this->user->update_session_infos();

		return $this->json_response([
			'success'	=> true,
			'block'		=> $block_name,
			'data'		=> $live_block->get_data($params),
			'time'		=> time(),
		]);
	}

	/**
	 * Create a JSON response with cache prevention headers.
	 *
	 * @param array $data   Response payload
	 * @param int   $status HTTP status code
	 * @return JsonResponse
	 */
	protected function json_response(array $data, $status = 200)
	{
		$response = new JsonResponse($data, $status);
		$response->headers->set('Cache-Control', 'private, no-store');
		$response->headers->set('X-Content-Type-Options', 'nosniff');

		return $response;
	}

	/**
	 * Validate a local page URL and convert it to a board-relative redirect.
	 *
	 * @param string $page Page URL sent by the client
	 * @return string Board-relative path with query string or empty string
	 */
	protected function get_local_redirect($page)
	{
		$page = trim((string) $page);

		if ($page === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $page))
		{
			return '';
		}

		// Request variables are HTML-escaped by phpBB.
		$page = html_entity_decode($page, ENT_COMPAT, 'UTF-8');

		$parts = parse_url($page);
		$board = parse_url(generate_board_url());

		if ($parts === false || $board === false || empty($parts['path']) || $parts['path'][0] !== '/')
		{
			return '';
		}

		if (isset($parts['user']) || isset($parts['pass']))
		{
			return '';
		}

		if (isset($parts['scheme']) || isset($parts['host']))
		{
			$scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
			$host = isset($parts['host']) ? strtolower($parts['host']) : '';
			$board_scheme = isset($board['scheme']) ? strtolower($board['scheme']) : '';
			$board_host = isset($board['host']) ? strtolower($board['host']) : '';

			$port = isset($parts['port']) ? (int) $parts['port'] : (($scheme === 'https') ? 443 : 80);
			$board_port = isset($board['port']) ? (int) $board['port'] : (($board_scheme === 'https') ? 443 : 80);

			if ($scheme === '' || $host === '' || $scheme !== $board_scheme || $host !== $board_host || $port !== $board_port)
			{
				return '';
			}
		}

		$decoded_path = $this->decode_redirect_part($parts['path']);

		if (preg_match('/[\x00-\x1F\x7F;]/', $decoded_path) || strpos($decoded_path, '//') !== false || strpos($decoded_path, '\\') !== false || preg_match('#(^|/)\.\.(/|$)#', $decoded_path))
		{
			return '';
		}

		$path = rawurldecode($parts['path']);

		$board_path = isset($board['path']) ? rtrim($board['path'], '/') : '';

		if ($board_path !== '')
		{
			if (strpos($path, $board_path . '/') !== 0)
			{
				return '';
			}

			$path = substr($path, strlen($board_path) + 1);
		}
		else
		{
			$path = ltrim($path, '/');
		}

		if ($path === '')
		{
			return '';
		}

		$redirect = $path;

		if (isset($parts['query']) && $parts['query'] !== '')
		{
			$query = $this->decode_redirect_part($parts['query']);

			if (preg_match('/[\x00-\x1F\x7F;]/', $query) || strpos($query, '\\') !== false)
			{
				return '';
			}

			$redirect .= '?' . $parts['query'];
		}

		return $redirect;
	}

	/**
	 * Decode percent-encoded sequences until the value stops changing.
	 *
	 * @param string $value Encoded URL component
	 * @return string Fully decoded value
	 */
	protected function decode_redirect_part($value)
	{
		while (($decoded = rawurldecode($value)) !== $value)
		{
			$value = $decoded;
		}

		return $value;
	}
}
