Структура проекта

├── README.md
├── sprint.migration/                 
├── local/
│   └── php_interface/
│       └── migrations/
│           └── IB_ADD_VACANCIES_20181115102324.php
├── parser/
│   ├── vacancy.csv                   
│   └── vacancy_import.php            
└── screenshots/                     

Установка

Перед установкой на существующий сайт рекомендуется сделать резервную копию базы данных и файлов. Миграция и импорт изменяют структуру и содержимое базы.

1. Разместить файлы

Итоговое расположение файлов внутри сайта:
<корень сайта>/
├── bitrix/
│   └── modules/
│       └── sprint.migration/
└── local/
    ├── php_interface/
    │   └── migrations/
    │       └── IB_ADD_VACANCIES_20181115102324.php
    └── parser/
        ├── vacancy.csv
        └── vacancy_import.php

Для Docker на Windows откройте cmd*, перейдите в каталог с `docker-compose.yml` и запустите окружение:

cd /d C:\Users\User\Desktop\my-bitrix-site\env-docker-main
docker-compose up -d

Следующие команды предполагают, что папка результата находится по пути `C:\Users\User\Desktop\task_4_result`. Если путь другой, замените его.

Создайте каталоги:
docker-compose exec php mkdir -p /opt/www/local/php_interface/migrations /opt/www/local/parser

Скопируйте файлы:
docker cp "C:\Users\User\Desktop\task_4_result\sprint.migration" dev_php:/opt/www/bitrix/modules/sprint.migration
docker cp "C:\Users\User\Desktop\task_4_result\local\php_interface\migrations\IB_ADD_VACANCIES_20181115102324.php" dev_php:/opt/www/local/php_interface/migrations/IB_ADD_VACANCIES_20181115102324.php
docker cp "C:\Users\User\Desktop\task_4_result\parser\vacancy.csv" dev_php:/opt/www/local/parser/vacancy.csv
docker cp "C:\Users\User\Desktop\task_4_result\parser\vacancy_import.php" dev_php:/opt/www/local/parser/vacancy_import.php


Команда копирования папки модуля рассчитана на то, что целевой каталог `sprint.migration` ещё не существует. Если модуль уже скопирован, не копируйте папку повторно: проверьте отсутствие лишней вложенности `sprint.migration/sprint.migration`.


2. Установить модуль миграций

1. Авторизуйтесь в административной части сайта.
2. Откройте Marketplace → Установленные решения:
   `http://localhost:8588/bitrix/admin/partner_modules.php?lang=ru`.
3. Найдите `sprint.migration`.
4. В меню действий строки выберите «Установить» и завершите установку.

3. Выполнить миграцию

Проверьте список миграций:
docker-compose exec php php /opt/www/bitrix/modules/sprint.migration/tools/migrate.php ls

До выполнения миграция должна иметь статус `New`.

Запустите только нужную миграцию:
docker-compose exec php php /opt/www/bitrix/modules/sprint.migration/tools/migrate.php up IB_ADD_VACANCIES_20181115102324

Ожидаемый результат:
IB_ADD_VACANCIES_20181115102324 (up) start
IB_ADD_VACANCIES_20181115102324 (up) success

Проверьте статус повторной командой `ls`: он должен измениться на `Installed`. Если миграция уже установлена, повторно запускать её не нужно.

При пустом списке миграций в веб-интерфейсе можно использовать приведённые консольные команды. В настройках модуля директория основной конфигурации должна указывать на `/opt/www/local/php_interface/migrations`.

4. Проверить ID инфоблока

В админке откройте Контент → Инфоблоки → Типы инфоблоков → Каталог (`CONTENT_RU`) и найдите инфоблок «Вакансии» с кодом `VACANCIES`.

В файле `parser/vacancy_import.php` указан ID тестового инфоблока:
$iblockId = 5;
(На другой установке ID может отличаться). Замените его фактическим ID инфоблока и заново скопируйте PHP-файл в контейнер. Парсер дополнительно проверяет, что у выбранного инфоблока код `VACANCIES`.

5. Проверить синтаксис и данные

Проверка синтаксиса:
docker-compose exec php php -l /opt/www/local/parser/vacancy_import.php

Предварительная проверка без записи:
docker-compose exec php php /opt/www/local/parser/vacancy_import.php

Для исходного CSV и пустого инфоблока ожидаются:
WARNING: skipped CSV record 173 (source 172): empty vacancy name.
MODE: CHECK ONLY (no writes)
CSV records: 175
Added: 0; already imported (skipped): 0; would add: 175

Сообщения `Missing enum` означают, что соответствующие значения списков будут созданы при импорте. В режиме проверки они не создаются.

6. Выполнить импорт

Для записи данных добавьте параметр `--import`:
docker-compose exec php php /opt/www/local/parser/vacancy_import.php --import

Ожидаемый итог первого успешного импорта исходного CSV:
CSV records: 175
Added: 175; already imported (skipped): 0; would add: 0

На последней строке должно быть `DONE`. В проверенном окружении при первом импорте также создано 16 значений списков. Их количество зависит от уже существующих значений в целевой базе.

7. Проверить результат

Откройте список элементов инфоблока «Вакансии», сбросьте фильтры и проверьте карточки элементов.

Для инфоблока с ID 5:
http://localhost:8588/bitrix/admin/iblock_element_admin.php?IBLOCK_ID=5&type=CONTENT_RU&lang=ru&find_section_section=-1

Проверьте основные поля и вкладку «Описание вакансии». Большинство записей исходного CSV неактивны, поэтому фильтр «Активность: Да» может скрывать значительную часть импортированных элементов.

Повторите предварительную проверку:
docker-compose exec php php /opt/www/local/parser/vacancy_import.php

После успешного импорта ожидается:
Added: 0; already imported (skipped): 175; would add: 0
New enum values: 0
DONE

Соответствие колонок CSV свойствам

Индексы указаны с нуля.

| Индекс | Данные CSV | Поле или свойство Битрикса |
|---|---|---|
| 0 | Номер записи | Основа для `XML_ID` |
| 1 | Комбинат | `OFFICE` |
| 2 | Местоположение | `LOCATION` |
| 3 | Название должности | `NAME` |
| 4 | Требования | `REQUIRE` |
| 5 | Обязанности | `DUTY` |
| 6 | Условия | `CONDITIONS` |
| 7 | Зарплата | `SALARY_TYPE`, `SALARY_VALUE` |
| 8 | Категория позиции | `TYPE` |
| 9 | Тип занятости | `ACTIVITY` |
| 10 | График работы | `SCHEDULE` |
| 11 | Сфера деятельности | `FIELD` |
| 12 | Email | `EMAIL` |
| 13 | Дополнительный текст | Не импортируется |
| 14 | Флаг активности | `ACTIVE` |

Свойство `DATE` заполняется текущей датой и временем импорта.

Особенности обработки

- Парсер запускается только из CLI; выполнение через браузер запрещено.
- CSV должен находиться рядом со скриптом. Используется штатный CSV-разбор с поддержкой запятых и переносов строк внутри кавычек.
- Для определения корня сайта скрипт предполагает расположение в `local/parser/`.
- Пустое значение зарплаты и `-` оставляют поля зарплаты незаполненными. Для «от», «до» и договорной зарплаты выбирается соответствующий тип, для остальных непустых значений — `=`. Значение зарплаты сохраняется строкой, включая пояснения из источника.
- Пустой флаг активности и `0` дают `ACTIVE=N`, остальные непустые значения — `ACTIVE=Y`, как в исходном примере задания.
- Несовпавшие значения списков создаются под исходными нормализованными названиями, без нечёткого сопоставления. Например, «Мантурово» и «Мантурово, Костромская область» остаются разными значениями.
- `XML_ID` формируется как `trainee_vacancy_csv_<номер>`. Ранее импортированные элементы с таким идентификатором пропускаются, но не обновляются. Защита не распознаёт вручную созданные дубли с другим `XML_ID`.
- Скрипт предназначен для одного последовательного запуска, а не для параллельного импорта из нескольких процессов.
- Импорт не является единой транзакцией: при ошибке ранее добавленные элементы и значения списков сохраняются. После устранения ошибки повторный запуск пропускает уже добавленные элементы.
- Номер исходной записи должен оставаться стабильным при повторных запусках. Для другого набора данных необходимо продумать отдельное пространство идентификаторов.
