# Live Board Update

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

- phpBB 3.3.0 или новее
- PHP 7.2 или 8.x

## Установка

1. Скопируйте расширение в `ext/rxu/liveboardupdate`.
2. Включите его в «Администрирование → Настройка → Управление расширениями».
3. Настройте блоки в «Администрирование → Расширения → Live board update».

## ACP

Страница настроек строится динамически по реестру блоков. Для каждого блока
доступны:

- включение/отключение;
- интервал обновления в секундах от 5 до 3600.

Настройки хранятся в конфиге под ключами:

- `liveboardupdate_<block>_enabled`
- `liveboardupdate_<block>_interval`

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
`rxu\liveboardupdate\blocks\live_block_interface`:

```php
<?php
namespace vendor\myext\blocks;

use rxu\liveboardupdate\blocks\live_block_interface;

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
возвращает языковой ключ, который используется в ACP. `is_available()`
проверяет, можно ли отдавать блок текущему пользователю (права, настройки
доски). Метод `get_data()` получает нормализованные параметры:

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
            - { name: rxu.liveboardupdate.live_block }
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
`rxu.liveboardupdate`:

```js
(function($, window) {
    'use strict';

    if (!window.rxu || !window.rxu.liveboardupdate || typeof window.rxu.liveboardupdate.registerBlock !== 'function') {
        return;
    }

    window.rxu.liveboardupdate.registerBlock('example', {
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
  `LOGGED_IN_USER_LIST` в `span[data-liveboardupdate]` и обновляет только их
  содержимое, не затрагивая `RECORD_USERS`, `LEGEND` и вставки других
  расширений. На страницах, где ядро ограничивает онлайн-список форумом
  (`viewforum.php`, `viewtopic.php`), клиент получает от слушателя заголовка
  страницы подписанный токен области; сервер проверяет его и отдаёт тот же
  список по форуму. Неподписанные или подменённые параметры области
  приводят к глобальному списку; гостям обновление по форуму не отдаётся,
  так как у гостевой сессии нет секретной соли для подписи.
- Для уведомлений без URL ссылка «отметить прочитанным» пересобирается с
  `redirect` на реальный URL текущей страницы; сервер принимает только
  локальные адреса и преобразует их в путь относительно корня phpBB.
- Собранные обновления уведомлений повторно привязывают AJAX-обработчики
  `data-ajax` через `phpbb.ajaxify`.
