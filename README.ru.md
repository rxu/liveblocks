# Live Blocks

English version: [README.md](README.md)

Расширение phpBB 3.3 для «живого» обновления элементов шапки без перезагрузки
страницы:

- список последних уведомлений и счётчик непрочитанных уведомлений;
- счётчик непрочитанных личных сообщений;
- список онлайн-пользователей (`TOTAL_USERS_ONLINE` и `LOGGED_IN_USER_LIST`).

Блоки обновляются независимо друг от друга, с собственным интервалом и
случайным разбросом (jitter). При скрытой вкладке опрос и heartbeat сессии
останавливаются, при возврате на вкладку — возобновляются. При ошибках
запроса интервал увеличивается (backoff).

## Требования

- phpBB 3.3.x (3.3.0 или новее; phpBB 4.0 не поддерживается)
- PHP 7.2 или 8.x

## Установка

1. Скопируйте расширение в `ext/rxu/liveblocks`.
2. Включите его в «Администрирование → Настройка → Управление расширениями».
3. Настройте блоки в «Администрирование → Расширения → Live blocks».

## ACP

Страница настроек строится динамически по реестру блоков. Для каждого блока
доступны:

- включение/отключение;
- интервал обновления в секундах от 5 до 3600.

Настройки хранятся в конфиге под ключами:

- `liveblocks_<block>_enabled`
- `liveblocks_<block>_interval`

Для встроенных блоков значения создаются миграцией. Для пользовательских
блоков отсутствующие ключи означают «включён» и интервал 60 секунд; при
сохранении настроек в ACP ключи создаются автоматически.

## Маршруты

- `/live/notifications` — блок уведомлений
- `/live/pm` — блок личных сообщений
- `/live/online` — блок онлайн-пользователей
- `/live/{block}` — общий маршрут для зарегистрированных блоков

Все маршруты отвечают только на AJAX-запросы (`X-Requested-With:
XMLHttpRequest`) и возвращают JSON-конверт:

```json
{
    "success": true,
    "block": "pm",
    "data": { "unread_count": 2 },
    "time": 1767225600
}
```

Ответы ошибок имеют вид `{"success": false, "block": "...", "error": "..."}`
с соответствующим HTTP-статусом. На валидных AJAX-запросах вызывается
`update_session_infos()`, что поддерживает сессию пользователя; `session_page`
при этом не изменяется.

## Создание собственного блока

Блок состоит из PHP-сервиса и клиентского обработчика.

### 1. PHP-сервис блока

Создайте класс, реализующий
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

Имя блока (`get_name()`) должно соответствовать `[a-z0-9_]+`. `get_title()`
возвращает языковой ключ, который используется в ACP. Live Blocks загружает
только свои языковые файлы, поэтому стороннее расширение должно само
загрузить свой языковой файл для ACP, например в обработчике
`core.user_setup` через языковой сервис
(`add_lang('common', 'vendor/myext')`). Метод `is_available()` проверяет,
можно ли отдавать блок текущему пользователю (права, настройки доски).
Метод `get_data()` получает нормализованные параметры:

- `redirect` — проверенный локальный путь текущей страницы (для ссылок
  «отметить прочитанным»).

Если блоку нужны собственные параметры запроса, внедрите сервис `@request` и
читайте их через него.

Зарегистрируйте сервис в `config/services.yml` расширения:

```yaml
services:
    vendor.myext.block.example:
        class: vendor\myext\blocks\example_block
        arguments:
            - '@config'
        tags:
            - { name: rxu.liveblocks.live_block }
```

После этого блок появится в реестре, общем маршруте `/live/{block}` и в
настройках ACP.

### 2. Клиентский обработчик

Подключите JS расширения, например через шаблон
`styles/all/template/event/overall_footer_after.html`:

```html
{% INCLUDEJS '@vendor_myext/example_block.js' %}
```

и зарегистрируйте обработчик в пространстве имён
`rxu.liveblocks`:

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

Обработчик может определить:

- `isActive(blockConfig)` — вернуть `false`, чтобы не опрашивать блок на
  текущей странице;
- `params(blockConfig)` — дополнительные GET-параметры запроса;
- `handle(data, blockConfig, response)` — обновление DOM по `response.data`.

Регистрация возможна и до готовности DOM, и после неё (обработчик запустится
сразу после регистрации). Обработчики встроенных блоков (`notifications`,
`pm`, `online`) используют тот же механизм.

## Примечания

- Онлайн-блок оборачивает исходные значения `TOTAL_USERS_ONLINE` и
  `LOGGED_IN_USER_LIST` в `span[data-liveblocks]` и обновляет только их
  содержимое, не затрагивая `RECORD_USERS`, `LEGEND` и вставки других
  расширений. На страницах, где ядро ограничивает онлайн-список форумом
  (`viewforum.php`, `viewtopic.php`), клиент получает от слушателя заголовка
  страницы подписанный токен области; сервер проверяет его и отдаёт тот же
  список по форуму. На каждом запросе сервер повторно проверяет, что форум
  существует и текущая сессия всё ещё может его просматривать (включая
  `FORUMS_ACCESS` для форумов с паролем). Неподписанные, подменённые или
  более не разрешённые параметры области приводят к глобальному списку;
  гостям обновление по форуму не отдаётся, так как у гостевой сессии нет
  секретной соли для подписи.
- Каждый запрос передаёт привязку к сессии страницы, отрисовавшей
  `LIVEBLOCKS_CONFIG` (`session_user_id` и `session_hash`). Если пользователь
  или сессия больше не совпадают, маршрут возвращает HTTP 403 с
  `error: "session_mismatch"`, и опрос на странице останавливается.
- Для уведомлений без URL ссылка «отметить прочитанным» пересобирается с
  `redirect` на реальный URL текущей страницы; сервер принимает только
  локальные адреса и преобразует их в путь относительно корня phpBB.
- Собранные обновления уведомлений повторно привязывают AJAX-обработчики
  `data-ajax` через `phpbb.ajaxify` и вызывают `phpbb.lazyLoadAvatars()` для
  лениво загружаемых аватаров.
- Префикс счётчика уведомлений вычисляется по исходному бейджу один раз,
  поэтому заголовки страниц, начинающиеся с числа в скобках (например, тема
  `(2024) Итоги`), не искажаются.
- Счётчики уведомлений и личных сообщений обновляются как в разметке prosilver
  (`strong.badge`), так и в шаблонах на её основе: поддерживаются элементы
  `.badge`, `.counter` и `strong`, а видимость переключается классами `hidden`
  и `non-zero` у `li.nav-icon`.
