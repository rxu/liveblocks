# Live Blocks

Russian version: [README.ru.md](README.ru.md)

phpBB 3.3 extension for live updates of header elements without reloading the
page:

- the latest notifications list and unread notifications counter;
- the unread private messages counter;
- the online users list (`TOTAL_USERS_ONLINE` and `LOGGED_IN_USER_LIST`).

Blocks are updated independently, each with its own interval and random jitter.
When the tab is hidden, polling and session heartbeat stop; when the tab becomes
visible again, they resume. Failed requests use exponential backoff.

## Requirements

- phpBB 3.3.x (3.3.0 or newer; phpBB 4.0 is not supported)
- PHP 7.2 or 8.x

## Installation

1. Copy the extension to `ext/rxu/liveblocks`.
2. Enable it in "Administration Control Panel → Customise → Manage extensions".
3. Configure the blocks in "Administration Control Panel → Extensions → Live
   blocks".

## ACP

The settings page is built dynamically from the block registry. For each block
you can configure:

- enabled/disabled state;
- refresh interval in seconds from 5 to 3600.

Settings are stored in the config under the following keys:

- `liveblocks_<block>_enabled`
- `liveblocks_<block>_interval`

Values for bundled blocks are created by the migration. For custom blocks,
missing keys mean "enabled" and a 60 second interval; saving settings in the ACP
creates the keys automatically.

## Routes

- `/live/notifications` — notifications block
- `/live/pm` — private messages block
- `/live/online` — online users block
- `/live/{block}` — generic route for registered blocks

All routes respond only to AJAX requests (`X-Requested-With:
XMLHttpRequest`) and return a JSON envelope:

```json
{
    "success": true,
    "block": "pm",
    "data": { "unread_count": 2 },
    "time": 1767225600
}
```

Error responses look like `{"success": false, "block": "...", "error": "..."}`
with the corresponding HTTP status. Valid AJAX requests call
`update_session_infos()` to keep the session alive; `session_page` is not
changed.

## Creating a custom block

A block consists of a PHP service and a client-side handler.

### 1. Block PHP service

Create a class implementing
`rxu\liveblocks\blocks\live_block_interface`:

```php
<?php
namespace vendor\myext\blocks;

use rxu\liveblocks\blocks\live_block_interface;

class example_block implements live_block_interface
{
    public function get_name()
    {
        return 'example';
    }

    public function get_title()
    {
        return 'MYEXT_BLOCK_EXAMPLE';
    }

    public function is_available()
    {
        return true;
    }

    public function get_data(array $params)
    {
        return ['value' => 42];
    }
}
```

The block name (`get_name()`) must match `[a-z0-9_]+`. `get_title()` returns a
language key used in the ACP. Live Blocks loads only its own language files, so
a third-party extension must load its own language file for the ACP, for
example in a `core.user_setup` listener via the language service
(`add_lang('common', 'vendor/myext')`). `is_available()` checks whether the
block can be served for the current user (permissions, board configuration).
`get_data()` receives normalized parameters:

- `redirect` — validated local path of the current page (for "mark read"
  links).

If the block needs its own request parameters, inject the `@request` service and
read them directly.

Register the service in the extension's `config/services.yml`:

```yaml
services:
    vendor.myext.block.example:
        class: vendor\myext\blocks\example_block
        arguments:
            - '@config'
        tags:
            - { name: rxu.liveblocks.live_block }
```

After that the block appears in the registry, the generic `/live/{block}` route
and the ACP settings page.

### 2. Client-side handler

Include the extension JS, for example via the
`styles/all/template/event/overall_footer_after.html` template:

```html
{% INCLUDEJS '@vendor_myext/example_block.js' %}
```

and register the handler in the `rxu.liveblocks` namespace:

```js
(function($, window) {
    'use strict';

    if (!window.rxu || !window.rxu.liveblocks || typeof window.rxu.liveblocks.registerBlock !== 'function') {
        return;
    }

    window.rxu.liveblocks.registerBlock('example', {
        isActive: function(blockConfig) {
            return $('[data-example-target]').length > 0;
        },
        params: function(blockConfig) {
            return { page: window.location.pathname + window.location.search };
        },
        handle: function(data, blockConfig, response) {
            $('[data-example-target]').text(data.value);
        }
    });
})(jQuery, window);
```

A handler may define:

- `isActive(blockConfig)` — return `false` to skip polling for this block on
  the current page;
- `params(blockConfig)` — extra GET parameters for the request;
- `handle(data, blockConfig, response)` — update the DOM using `response.data`.

Registration works both before and after DOM ready (the handler starts
immediately after registration if the DOM is already ready). The built-in
handlers (`notifications`, `pm`, `online`) use the same mechanism.

## Notes

- The online block wraps the original `TOTAL_USERS_ONLINE` and
  `LOGGED_IN_USER_LIST` values in `span[data-liveblocks]` elements and
  updates only their contents, leaving `RECORD_USERS`, `LEGEND` and content
  injected by other extensions untouched. On pages where core scopes the
  online list to a forum (`viewforum.php`, `viewtopic.php`), the client
  receives a session-signed scope token from the page-header listener; the
  server validates it and serves the same forum-scoped list. On every request
  the server re-checks that the forum still exists and that the current
  session may still view it (including `FORUMS_ACCESS` for passworded forums).
  Unsigned, forged or no-longer-allowed scope parameters fall back to the
  global list; guests do not get scoped live updates because they have no
  secret signing salt.
- Every request carries the session binding of the page that rendered
  `LIVEBLOCKS_CONFIG` (`session_user_id` and `session_hash`). If the user or
  session no longer matches, the endpoint returns HTTP 403 with
  `error: "session_mismatch"` and the page stops polling.
- For notifications without a URL, the "mark read" link is rebuilt with
  `redirect` pointing to the real current page URL; the server accepts only
  local addresses and converts them to a path relative to the phpBB root.
- Rendered notification updates rebind `data-ajax` handlers via
  `phpbb.ajaxify` and call `phpbb.lazyLoadAvatars()` for lazy-loaded avatars.
- The notification title prefix is computed from the initial unread badge
  once, so page titles starting with a number in parentheses (for example a
  topic called `(2024) Results`) are not altered.
- Notification and private message counters are updated for the prosilver
  markup (`strong.badge`) as well as for custom templates based on it: the
  extension supports `.badge`, `.counter` and `strong` count elements and
  toggles visibility with the `hidden` and `non-zero` classes on
  `li.nav-icon`.
