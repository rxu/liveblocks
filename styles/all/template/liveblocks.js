/* global jQuery, phpbb */

(function($, window, document) {
	'use strict';

	var root = window.rxu = window.rxu || {};
	var lbu = root.liveblocks = root.liveblocks || {};
	var handlers = lbu.liveBlocks = lbu.liveBlocks || {};
	var config = window.LIVEBLOCKS_CONFIG;
	var blockConfigs = {};
	var instances = {};
	var attempted = {};
	var started = false;
	var lastNotificationsHtml = null;
	var baseTitle = null;

	if (config && Array.isArray(config.blocks)) {
		$.each(config.blocks, function(index, blockConfig) {
			if (blockConfig && typeof blockConfig.name === 'string' && typeof blockConfig.url === 'string') {
				blockConfigs[blockConfig.name] = blockConfig;
			}
		});
	}

	function getDelay(interval, failures) {
		var seconds = Math.max(5, parseInt(interval, 10) || 60);

		if (failures > 0) {
			seconds = Math.min(seconds * Math.pow(2, Math.min(failures, 4)), 600);
		}

		var maxJitter = Math.min(seconds * 0.25, 15);

		return Math.round((seconds + Math.random() * maxJitter) * 1000);
	}

	function schedule(instance, delay) {
		if (document.hidden || instance.stopped) {
			return;
		}

		if (instance.timer) {
			window.clearTimeout(instance.timer);
		}

		instance.timer = window.setTimeout(function() {
			instance.timer = null;
			poll(instance);
		}, delay);
	}

	function poll(instance) {
		if (document.hidden || instance.stopped || instance.xhr) {
			return;
		}

		var params = $.extend({}, instance.config.params || {});

		if (typeof instance.handler.params === 'function') {
			params = $.extend(params, instance.handler.params(instance.config) || {});
		}

		if (config && config.session && typeof config.session === 'object') {
			params = $.extend(params, {
				session_user_id: config.session.user_id,
				session_hash: config.session.hash
			});
		}

		instance.xhr = $.ajax({
			url: instance.config.url,
			type: 'GET',
			data: params,
			dataType: 'json',
			cache: false,
			timeout: 20000
		});

		instance.xhr.done(function(response) {
			if (response && response.success) {
				instance.failures = 0;

				if (typeof instance.handler.handle === 'function') {
					instance.handler.handle(response.data, instance.config, response);
				}
			} else {
				instance.failures++;
			}
		}).fail(function(jqXHR) {
			if (jqXHR && (jqXHR.status === 403 || jqXHR.status === 404)) {
				instance.stopped = true;
			} else {
				instance.failures++;
			}
		}).always(function() {
			instance.xhr = null;

			if (document.hidden || instance.stopped || instance.timer) {
				return;
			}

			if (instance.refreshAfter) {
				instance.refreshAfter = false;
				schedule(instance, Math.round(50 + Math.random() * 450));
			} else {
				schedule(instance, getDelay(instance.config.interval, instance.failures));
			}
		});
	}

	function tryStart(name) {
		if (attempted[name] || !blockConfigs[name] || !handlers[name]) {
			return;
		}

		var blockConfig = blockConfigs[name];
		var handler = handlers[name];

		attempted[name] = true;

		if (typeof handler.isActive === 'function' && !handler.isActive(blockConfig)) {
			return;
		}

		instances[name] = {
			name: name,
			config: blockConfig,
			handler: handler,
			xhr: null,
			timer: null,
			failures: 0,
			stopped: false,
			refreshAfter: false
		};

		schedule(instances[name], getDelay(blockConfig.interval, 0));
	}

	function pauseAll() {
		$.each(instances, function(name, instance) {
			if (instance.timer) {
				window.clearTimeout(instance.timer);
				instance.timer = null;
			}
		});
	}

	function resumeAll() {
		if (document.hidden) {
			return;
		}

		$.each(instances, function(name, instance) {
			if (instance.stopped) {
				return;
			}

			if (instance.xhr) {
				instance.refreshAfter = true;
			} else {
				schedule(instance, Math.round(50 + Math.random() * 950));
			}
		});
	}

	function bindAjax($elements) {
		if (typeof window.phpbb === 'undefined' || typeof window.phpbb.ajaxify !== 'function') {
			return;
		}

		$elements.each(function() {
			var $element = $(this);
			var ajax = $element.attr('data-ajax');

			if (!ajax || ajax === 'false') {
				return;
			}

			var filter = $element.attr('data-filter');
			filter = (filter !== undefined && typeof window.phpbb.getFunctionByName === 'function') ? window.phpbb.getFunctionByName(filter) : null;

			window.phpbb.ajaxify({
				selector: this,
				refresh: $element.attr('data-refresh') !== undefined,
				filter: filter,
				callback: (ajax !== 'true') ? ajax : null
			});
		});
	}

	function findCounter($container) {
		var $counter = $container.find('.badge, .counter').first();

		if ($counter.length) {
			return $counter;
		}

		return $container.find('strong').first();
	}

	function getPmLink() {
		return $('a[href*="i=pm"]').filter(function() {
			return findCounter($(this)).length > 0;
		}).first();
	}

	function updateCounter($container, count) {
		var $counter = findCounter($container);

		if (!$counter.length) {
			return;
		}

		$counter.text(count).toggleClass('hidden', count === 0);

		var $navItem = $container.closest('li.nav-icon');

		if ($navItem.length) {
			$navItem.toggleClass('non-zero', count > 0);
		}
	}

	function getBaseTitle() {
		if (baseTitle !== null) {
			return baseTitle;
		}

		var title = $('title').text();
		var $counter = findCounter($('#notification_list_button'));
		var initialCount = $counter.length ? parseInt($counter.text(), 10) || 0 : 0;

		if (initialCount > 0) {
			title = title.replace(new RegExp('^\\(' + initialCount + '\\)\\s*'), '');
		}

		baseTitle = title;

		return baseTitle;
	}

	function updateTitle(count) {
		var $title = $('title');

		if (!$title.length) {
			return;
		}

		$title.text((count > 0 ? '(' + count + ') ' : '') + getBaseTitle());
	}

	function updateNotifications(data) {
		if (!data) {
			return;
		}

		var $list = $('#notification_list');

		if (!$list.length) {
			return;
		}

		var $ul = $list.find('ul').first();

		if (typeof data.html === 'string' && $ul.length && data.html !== lastNotificationsHtml) {
			$ul.html(data.html);
			lastNotificationsHtml = data.html;
			bindAjax($ul.find('[data-ajax]'));

			if (typeof window.phpbb !== 'undefined' && typeof window.phpbb.lazyLoadAvatars === 'function') {
				window.phpbb.lazyLoadAvatars();
			}
		}

		var count = parseInt(data.unread_count, 10) || 0;
		var $button = $('#notification_list_button');

		if ($button.length) {
			updateCounter($button, count);
		}

		updateTitle(count);

		var $markAll = $('#mark_all_notifications');
		var $settings = $list.find('.dropdown-contents .header .header_settings');

		if (count > 0) {
			if ($markAll.length) {
				$markAll.find('a').attr('href', data.mark_all_url || '');
			} else if ($settings.length && data.mark_all_url) {
				var $link = $('<a></a>')
					.attr('href', data.mark_all_url)
					.attr('data-ajax', 'notification.mark_all_read')
					.text(data.mark_all_label || '');

				$markAll = $('<span id="mark_all_notifications"></span>')
					.append(document.createTextNode(' \u2022 '))
					.append($link);

				$settings.append($markAll);
				bindAjax($link);
			}
		} else {
			$markAll.remove();
		}
	}

	/**
	 * Register a client-side handler for a live block.
	 *
	 * Handler object may define:
	 * - isActive(blockConfig): return false to skip polling for this page;
	 * - params(blockConfig): return extra query parameters for the request;
	 * - handle(data, blockConfig, response): apply the received block data.
	 *
	 * @param {string} name Block name
	 * @param {object} handler Block handler
	 */
	lbu.registerBlock = function(name, handler) {
		if (typeof name !== 'string' || !handler) {
			return;
		}

		handlers[name] = handler;
		lbu.liveBlocks[name] = handler;

		if (started) {
			tryStart(name);
		}
	};

	lbu.registerBlock('notifications', {
		isActive: function() {
			return $('#notification_list').length > 0;
		},
		params: function() {
			return {
				page: window.location.pathname + window.location.search
			};
		},
		handle: updateNotifications
	});

	lbu.registerBlock('pm', {
		isActive: function() {
			return getPmLink().length > 0;
		},
		handle: function(data) {
			if (!data) {
				return;
			}

			var count = parseInt(data.unread_count, 10) || 0;
			updateCounter(getPmLink(), count);
		}
	});

	lbu.registerBlock('online', {
		isActive: function() {
			return $('[data-liveblocks="total_online"], [data-liveblocks="online_userlist"]').length > 0;
		},
		handle: function(data) {
			if (!data) {
				return;
			}

			if (typeof data.total_online === 'string') {
				$('[data-liveblocks="total_online"]').html(data.total_online);
			}

			if (typeof data.online_userlist === 'string') {
				$('[data-liveblocks="online_userlist"]').html(data.online_userlist);
			}
		}
	});

	$(document).on('visibilitychange', function() {
		if (document.hidden) {
			pauseAll();
		} else {
			resumeAll();
		}
	});

	$(window).on('pageshow', function(event) {
		if (event.originalEvent && event.originalEvent.persisted) {
			resumeAll();
		}
	});

	$(function() {
		started = true;
		getBaseTitle();

		$.each(blockConfigs, function(name) {
			tryStart(name);
		});
	});
})(jQuery, window, document);
