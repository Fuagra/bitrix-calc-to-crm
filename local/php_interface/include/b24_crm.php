<?php
/**
 * Интеграция калькуляторов с Битрикс24: создание/обновление лида через REST-вебхук.
 *
 * Подключение в обработчике калькулятора (после prolog_before.php):
 *   require_once $_SERVER["DOCUMENT_ROOT"] . "/local/php_interface/include/b24_crm.php";
 *
 * Настройка (однократно, админка → Настройки → Инструменты → Командная PHP-строка):
 *   \Bitrix\Main\Config\Option::set('main', 'B24_WEBHOOK_URL',
 *       'https://<домен>.bitrix24.ru/rest/<id>/<ключ>/');
 *
 * Вебхук создаётся в Битрикс24: «Разработчикам» → «Другое» → «Вебхуки», права: CRM.
 * Если опция пустая — интеграция выключена, форма работает как раньше.
 *
 * Логика «номер проектного решения»:
 *  - если в Б24 уже есть лид с таким номером — лид ОБНОВЛЯЕТСЯ
 *    (дата последнего переподбора = сейчас, ссылки на КП/ЛК, комментарий, суммы);
 *  - если нет — создаётся НОВЫЙ лид (дата первого подбора = сейчас).
 *
 * Суммы: SUMM входит нормализацией (пробелы/неразрывные пробелы/запятая → float).
 * Поля «Стоимость продажи» и «Себестоимость закупки» в Б24 имеют тип double —
 * передаются ЧИСЛАМИ (round(..., 2)), форматированные строки не принимаются.
 * b24MoneyFormat() оставлен на случай появления строковых денежных полей.
 *
 * Ошибки Битрикс24 (сеть, 4xx/5xx, undefined function) не влияют на ответ
 * пользователю: пишутся в лог (AddMessage2Log), функция возвращает false.
 *
 * Пример вызова (после успешного сохранения заявки и отправки ТКП):
 *
 *   b24CreateCalcLead([
 *       'FORM_TYPE'    => 'КБ-2',          // КВ-1 / КБ-2 / КП-3 / КХ-13 / КЗ-8
 *       'CALCULATOR'   => 'Бойлеры косвенного нагрева',
 *       'NUMBER'       => $name_id,                       // номер расчёта
 *       'NAME'         => $name,
 *       'PHONE'        => $phone,
 *       'EMAIL'        => $email,
 *       'ORGANIZATION' => $organization,                  // название организации
 *       'ORG_ROLE'     => $org_role,                      // роль организации: 1..6 или текст
 *       'FEEDBACK'     => $feedback,                      // как связаться: 1..3 или текст
 *       'OBJECT'       => $object,
 *       'ADDRESS'      => $adress,
 *       'COMMENT'      => $comment,
 *       'TKP_LINK'     => $fullLink,
 *       'USER_LINK'    => $user_link,                     // ссылка на ЛК
 *       'SUMM'         => $summ,
 *       'ADDITIONALLY' => implode("\n", $aditionally_desc_parts),
 *       'PAGE_URL'     => $_SERVER['HTTP_REFERER'] ?? '',
 *   ]);
 */

// ---------------------------------------------------------------------------
// КОДЫ ПОЛЕЙ В БИТРИКС24 (подтверждены по crm.lead.fields, formLabel)
// ---------------------------------------------------------------------------
define('B24_UF_PROJECT_NUMBER', 'UF_CRM_1794828955861');  // «Номер проектного решения (при формировании ТКП на калькуляторе)» (строка)
define('B24_UF_FIRST_PICK_DATE', 'UF_CRM_1794828964640'); // «Дата первого подбора» (дата)
define('B24_UF_LAST_RECALC_DATE', 'UF_CRM_1794828991964');// «Дата последнего переподбора» (дата)
define('B24_UF_TKP_LINK', 'UF_CRM_1794829003691');        // «Ссылка на коммерческое предложение с калькулятора» (url)
define('B24_UF_LK_LINK', 'UF_CRM_1794829011515');         // «Ссылка на личный кабинет зарегистрированного пользователя» (url)
define('B24_UF_FORM_TYPE', 'UF_CRM_1794826742501');       // «Тип формы (активная)» (список)
define('B24_UF_ORG_ROLE', 'UF_CRM_1794828819858');        // «Роль организации (тип организации)» (список)
define('B24_UF_FEEDBACK', 'UF_CRM_1796040843250');        // «Как связаться:» (список)
define('B24_UF_OBJECT_NAME', 'UF_CRM_1671447350323');  // «Название Объекта проектирования или строительства» (строка)
define('B24_UF_SUMM', 'UF_CRM_1796034401222');            // «Стоимость продажи» (double — только число!)
define('B24_UF_COST', 'UF_CRM_1671450511536');            // «Себестоимость закупки» (double — только число!)

/**
 * Форматирование суммы для передачи в Б24.
 *  - нормализует вход: «1 234 567,89» / «1 234 567.89» / число → float;
 *  - грузит модуль sale и использует CurrencyFormat(), если он доступен;
 *  - иначе — собственное форматирование «1 234 567,89 ₽».
 * Возвращает '' при пустом/некорректном входе.
 */
if (!function_exists('b24MoneyFormat')) {
    function b24MoneyFormat($value): string
    {
        $value = str_replace(["\xC2\xA0", ' '], '', (string)$value); // неразрывный пробел + обычный
        $value = str_replace(',', '.', $value);
        if (!is_numeric($value)) {
            return '';
        }
        $num = (float)$value;

        \Bitrix\Main\Loader::includeModule('sale');
        if (function_exists('CurrencyFormat')) {
            return CurrencyFormat($num, 'RUB');
        }
        return number_format($num, 2, ',', ' ') . ' ₽';
    }
}

/** Явный код типа формы => ID варианта списка «Тип формы» в Б24 */
function b24FormTypeId(string $code): int
{
    static $map = [
        'КВ-1' => 987,
        'КБ-2' => 989,
        'КП-3' => 991,
        'КХ-13' => 993,
        'КЗ-8' => 995,
    ];
    return $map[mb_strtoupper(trim($code))] ?? 0;
}

/**
 * Роль организации (селект «Выберите тип Организации») => ID варианта в Б24.
 * Принимает номер value (1..6) или текст варианта.
 */
function b24OrgRoleEnumId($role): int
{
    static $byNumber = [
        1 => 997, // Проектная
        2 => 999, // Смежный производитель (в Б24 без пояснения в скобках)
        3 => 1001,// Генподрядчик
        4 => 1003,// Субподрядчик (монтажная)
        5 => 1007,// Торговая -> в Б24 «Торговая компания»
        6 => 1005,// Конечный пользователь
    ];
    $role = trim((string)$role);
    if ($role !== '' && is_numeric($role) && isset($byNumber[(int)$role])) {
        return $byNumber[(int)$role];
    }
    // запасной вариант — по тексту (если приходит строка, а не номер)
    static $byText = [
        'проектн' => 997,
        'смежн'   => 999,
        'генподряд' => 1001,
        'субподряд' => 1003,
        'торгов'  => 1007,
        'конечн'  => 1005,
    ];
    $lower = mb_strtolower($role);
    foreach ($byText as $needle => $id) {
        if (mb_strpos($lower, $needle) !== false) {
            return $id;
        }
    }
    return 0;
}

/**
 * «Как связаться» (селект feedback: value 1..3) => ID варианта в Б24.
 * Принимает номер value или текст варианта.
 */
function b24FeedbackEnumId($feedback): int
{
    static $byNumber = [
        1 => 1441, // Предоставить контакты эксперта
        2 => 1443, // Прошу связаться со мной
        3 => 1445, // Персональный консультант не потребуется
    ];
    $feedback = trim((string)$feedback);
    if ($feedback !== '' && is_numeric($feedback) && isset($byNumber[(int)$feedback])) {
        return $byNumber[(int)$feedback];
    }
    // запасной вариант — по тексту
    static $byText = [
        'предоставить контакты' => 1441,
        'прошу связаться'       => 1443,
        'не потребуется'        => 1445,
    ];
    $lower = mb_strtolower($feedback);
    foreach ($byText as $needle => $id) {
        if (mb_strpos($lower, $needle) !== false) {
            return $id;
        }
    }
    return 0;
}

/** Единый вызов REST-метода вебхука. Возвращает декодированный ответ или бросает Exception. */
function b24RestCall(string $webhook, string $method, array $params): array
{
    $url = rtrim($webhook, '/') . '/' . $method . '.json';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response  = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlError) {
        throw new \Exception('curl: ' . $curlError);
    }
    $result = json_decode((string)$response, true);
    if ($httpCode !== 200 || !is_array($result) || isset($result['error'])) {
        $errorText = (is_array($result) && isset($result['error_description']))
            ? $result['error_description']
            : 'HTTP ' . $httpCode . ': ' . mb_substr((string)$response, 0, 500);
        throw new \Exception($errorText);
    }
    return $result;
}

/** Ищет существующий лид по номеру проектного решения. 0 — не найден. */
function b24FindLeadIdByProjectNumber(string $webhook, string $number): int
{
    $result = b24RestCall($webhook, 'crm.lead.list', [
        'order'  => ['ID' => 'DESC'],
        'filter' => [B24_UF_PROJECT_NUMBER => $number],
        'select' => ['ID'],
    ]);
    return (int)($result['result'][0]['ID'] ?? 0);
}

if (!function_exists('b24CreateCalcLead')) {

    /**
     * Создаёт (или обновляет при повторном расчёте) лид в Битрикс24
     * по данным заявки калькулятора.
     *
     * @param array $arData См. пример в шапке файла.
     * @return bool true — лид создан/обновлён; false — выключено или ошибка (залогирована).
     */
    function b24CreateCalcLead(array $arData)
    {
        try {
            $webhook = \Bitrix\Main\Config\Option::get('main', 'B24_WEBHOOK_URL');
            if (!$webhook) {
                return false; // интеграция не настроена — просто пропускаем
            }

            $calculator = trim((string)($arData['CALCULATOR'] ?? 'Калькулятор'));
            $number     = trim((string)($arData['NUMBER'] ?? ''));
            $today      = date('Y-m-d');

            $title = 'Заявка с калькулятора «' . $calculator . '»';
            if ($number !== '') {
                $title .= ' №' . $number;
            }

            // ---- Текст комментария лида ----
            $lines = [];
            if (!empty($arData['COMMENT'])) {
                $lines[] = 'Комментарий: ' . $arData['COMMENT'];
            }

            $summary = $arData['SUMMARY'] ?? [];
            if ($summary) {
                $lines[] = '';
                $lines[] = 'Параметры расчёта:';
                foreach ($summary as $key => $value) {
                    // Поддерживаем и список строк, и ассоциативный массив «Параметр» => значение
                    $lines[] = is_int($key) ? (string)$value : $key . ': ' . $value;
                }
            }

            if (!empty($arData['PRODUCT'])) {
                $lines[] = '';
                $lines[] = 'Основной товар:';
                $lines[] = $arData['PRODUCT'];
            }
            if (!empty($arData['ADDITIONALLY'])) {
                $additionally = $arData['ADDITIONALLY'];
                if (is_array($additionally)) {
                    $additionally = implode("\n", $additionally);
                }
                if (empty($arData['PRODUCT'])) {
                    $lines[] = '';
                }
                $lines[] = 'Доп. оборудование:';
                $lines[] = $additionally;
            }

            if (!empty($arData['TKP_LINK'])) {
                $lines[] = '';
                $lines[] = 'ТКП: ' . $arData['TKP_LINK'];
            }

            // ---- Поля лида ----
            $fields = [
                'TITLE'              => $title,
                'NAME'               => (string)($arData['NAME'] ?? ''),
                'COMPANY_TITLE'      => (string)($arData['ORGANIZATION'] ?? ''), // ВАЖНО: COMPANY_NAME не существует!
                'COMMENTS'           => implode("\n", $lines),
                'SOURCE_ID'          => 'WEB',
                'SOURCE_DESCRIPTION' => (string)($arData['PAGE_URL'] ?? ''),
                'ASSIGNED_BY_ID'     => 1, // ответственный за лида (ID пользователя на портале Б24)
            ];

            if (!empty($arData['PHONE'])) {
                $fields['PHONE'] = [['VALUE' => $arData['PHONE'], 'VALUE_TYPE' => 'WORK']];
            }
            if (!empty($arData['EMAIL'])) {
                $fields['EMAIL'] = [['VALUE' => $arData['EMAIL'], 'VALUE_TYPE' => 'WORK']];
            }

            // «Название Объекта проектирования или строительства» (UF, строка)
            if (!empty($arData['OBJECT'])) {
                $fields[B24_UF_OBJECT_NAME] = $arData['OBJECT'];
            }
            // «Адрес» — штатное поле лида
            if (!empty($arData['ADDRESS'])) {
                $fields['ADDRESS'] = $arData['ADDRESS'];
            }

            // Пользовательские поля из ТЗ
            if ($number !== '') {
                $fields[B24_UF_PROJECT_NUMBER] = $number;
            }
            $fields[B24_UF_FIRST_PICK_DATE] = $today;      // дата первого подбора = дата создания лида

            if (!empty($arData['TKP_LINK'])) {
                $fields[B24_UF_TKP_LINK] = $arData['TKP_LINK']; // ссылка на КП с калькулятора
            }
            if (!empty($arData['USER_LINK'])) {
                $fields[B24_UF_LK_LINK] = $arData['USER_LINK']; // ссылка на личный кабинет
            }
            if (!empty($arData['SUMM'])) {
                // сырое число: нормализуем «1 234 567,89» / «1 234 567.89» → float
                $summRaw = (float)str_replace(["\xC2\xA0", ' ', ','], ['', '', '.'], (string)$arData['SUMM']);
                // «Стоимость продажи» — поле типа double → ТОЛЬКО число
                $fields[B24_UF_SUMM] = $summRaw;
                // «Себестоимость закупки» — поле типа double → ТОЛЬКО число
                $fields[B24_UF_COST] = round($summRaw * 0.727, 2);
            }

            // «Тип формы» — только явный код из вызова (КВ-1, КБ-2, ...)
            $formTypeId = b24FormTypeId((string)($arData['FORM_TYPE'] ?? ''));
            if ($formTypeId > 0) {
                $fields[B24_UF_FORM_TYPE] = $formTypeId;
            }

            // «Роль организации» — номер из селекта (1..6) или текст
            $orgRoleId = b24OrgRoleEnumId($arData['ORG_ROLE'] ?? '');
            if ($orgRoleId > 0) {
                $fields[B24_UF_ORG_ROLE] = $orgRoleId;
            }

            // «Как связаться» — номер из селекта feedback (1..3) или текст
            $feedbackId = b24FeedbackEnumId($arData['FEEDBACK'] ?? '');
            if ($feedbackId > 0) {
                $fields[B24_UF_FEEDBACK] = $feedbackId;
            }

            // ---- Создание или обновление ----
            $leadId = ($number !== '') ? b24FindLeadIdByProjectNumber($webhook, $number) : 0;

            if ($leadId > 0) {
                // Пользователь переподобрал по тому же ТКП — обновляем существующий лид
                $updateFields = [
                    'COMMENTS'              => $fields['COMMENTS'],
                    'SOURCE_DESCRIPTION'    => $fields['SOURCE_DESCRIPTION'],
                    B24_UF_LAST_RECALC_DATE => $today,   // дата последнего переподбора = дата изменения
                ];
                if (!empty($arData['TKP_LINK'])) {
                    $updateFields[B24_UF_TKP_LINK] = $arData['TKP_LINK'];
                }
                if (!empty($arData['USER_LINK'])) {
                    $updateFields[B24_UF_LK_LINK] = $arData['USER_LINK'];
                }
                if (!empty($arData['SUMM'])) {
                    $updateFields[B24_UF_SUMM] = $fields[B24_UF_SUMM];
                    $updateFields[B24_UF_COST] = $fields[B24_UF_COST];
                }
                if (!empty($arData['OBJECT'])) {
                    $updateFields[B24_UF_OBJECT_NAME] = $arData['OBJECT'];
                }
                if (!empty($arData['ADDRESS'])) {
                    $updateFields['ADDRESS'] = $arData['ADDRESS'];
                }
                if ($orgRoleId > 0) {
                    $updateFields[B24_UF_ORG_ROLE] = $orgRoleId;
                }
                if ($feedbackId > 0) {
                    $updateFields[B24_UF_FEEDBACK] = $feedbackId;
                }
                if (!empty($arData['PHONE'])) {
                    $updateFields['PHONE'] = $fields['PHONE'];
                }
                if (!empty($arData['EMAIL'])) {
                    $updateFields['EMAIL'] = $fields['EMAIL'];
                }
                b24RestCall($webhook, 'crm.lead.update', [
                    'id'     => $leadId,
                    'fields' => $updateFields,
                ]);
                AddMessage2Log('B24: обновлён лид #' . $leadId . ' (переподбор ' . $number . ')', 'b24_crm');
            } else {
                $result = b24RestCall($webhook, 'crm.lead.add', [
                    'fields' => $fields,
                    'params' => ['REGISTER_SONET_EVENT' => 'Y'],
                ]);
                AddMessage2Log('B24: создан лид #' . ($result['result'] ?? '?') . ' (' . $title . ')', 'b24_crm');
            }

            return true;

        } catch (\Throwable $e) {
            // Ошибка интеграции не должна влиять на заявку и ответ пользователю
            AddMessage2Log('B24 интеграция: ' . $e->getMessage(), 'b24_crm');
            return false;
        }
    }
}
