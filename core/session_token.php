<?php
/**
 *
 * Live Blocks extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, rxu, https://www.phpbbguru.net
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace rxu\liveblocks\core;

class session_token
{
	/**
	 * Build a token binding a rendered page to the current user session.
	 *
	 * @param \phpbb\user $user User object
	 * @return string Empty string when the session cannot be bound
	 */
	public static function generate(\phpbb\user $user)
	{
		$session_id = (string) $user->session_id;

		if ($session_id === '')
		{
			return '';
		}

		$user_id = (int) ($user->data['user_id'] ?? ANONYMOUS);
		$salt = (string) ($user->data['user_form_salt'] ?? '');
		$payload = $user_id . '|' . $session_id;

		return ($salt !== '') ? hash_hmac('sha256', $payload, $salt) : hash('sha256', $payload);
	}

	/**
	 * Validate a session token for the current user.
	 *
	 * @param int         $user_id User id from the request
	 * @param string      $token   Token from the request
	 * @param \phpbb\user $user    Current user object
	 * @return bool
	 */
	public static function is_valid($user_id, $token, \phpbb\user $user)
	{
		$current_user_id = (int) ($user->data['user_id'] ?? ANONYMOUS);

		if ((int) $user_id !== $current_user_id)
		{
			return false;
		}

		$expected = self::generate($user);

		return $expected !== '' && hash_equals($expected, (string) $token);
	}
}
