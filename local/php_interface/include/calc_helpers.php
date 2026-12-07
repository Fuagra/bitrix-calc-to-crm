<?php
/**
 * Общие функции для калькуляторов подбора (calc1, calc2, calc3, calc9).
 * Подключается из /bitrix/php_interface/init.php
 */

if (!function_exists('getPostValue')) {
	function getPostValue($key)
	{
		return isset($_POST[$key]) ? trim((string)$_POST[$key]) : '';
	}
}

if (!function_exists('countUniqueChars')) {
	function countUniqueChars($value)
	{
		$value = mb_strtolower(trim($value), 'UTF-8');
		$value = preg_replace('/\s+/u', '', $value);

		if ($value === '') {
			return 0;
		}

		$chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);

		return count(array_unique($chars));
	}
}

if (!function_exists('isGibberish')) {
	function isGibberish($value)
	{
		$value = mb_strtolower(trim($value), 'UTF-8');
		$value = preg_replace('/\s+/u', '', $value);

		if ($value === '') {
			return true;
		}

		if (preg_match('/(.)\1{5,}/u', $value)) {
			return true;
		}

		$sequences = [
			'abcdef',
			'bcdefg',
			'cdefgh',
			'defghi',
			'efghij',
			'fghijk',
			'ghijkl',
			'123456',
			'234567',
			'345678',
			'456789',
			'987654',
			'876543',
			'765432',
			'654321',
		];

		foreach ($sequences as $sequence) {
			if (mb_strpos($value, $sequence) !== false) {
				return true;
			}
		}

		return false;
	}
}

if (!function_exists('validateCalcContactFields')) {
	/**
	 * Валидация контактных полей формы ТКП.
	 * Ключи массива совпадают с атрибутами name инпутов — js вешает по ним класс .error
	 *
	 * @return array [field => message], пустой массив если ошибок нет
	 */
	function validateCalcContactFields()
	{
		$required = [
			'name' => 'ФИО',
			'organization' => 'Организация',
			'phone' => 'Телефон',
			'email' => 'Email',
		];

		$errors = [];

		foreach ($required as $field => $field_name) {
			if (getPostValue($field) === '') {
				$errors[$field] = $field_name . ' — обязательное поле';
			}
		}

		$name = getPostValue('name');
		if ($name !== '' && countUniqueChars($name) < 4) {
			$errors['name'] = 'ФИО должно содержать минимум 4 разных символа';
		}

		$phone = getPostValue('phone');
		if ($phone !== '') {
			$phoneDigits = preg_replace('/\D+/', '', $phone);

			if (strlen($phoneDigits) < 8 || strlen($phoneDigits) > 12) {
				$errors['phone'] = 'Телефон должен содержать от 8 до 12 цифр';
			}
		}

		$email = getPostValue('email');
		if ($email !== '') {
			if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$errors['email'] = 'Укажите корректный Email';
			} else {
				$emailParts = explode('@', $email);

				if (count($emailParts) !== 2 || strpos($emailParts[1], '.') === false) {
					$errors['email'] = 'Укажите корректный Email';
				} elseif (isGibberish($emailParts[0]) || isGibberish($emailParts[1])) {
					$errors['email'] = 'Укажите корректный Email';
				}
			}
		}

		$object = getPostValue('object');
		if ($object !== '' && countUniqueChars($object) < 10) {
			$errors['object'] = 'Название объекта должно содержать минимум 10 разных символов';
		}

		$adress = getPostValue('adress');
		if ($adress !== '' && countUniqueChars($adress) < 10) {
			$errors['adress'] = 'Адрес должен содержать минимум 10 разных символов';
		}

		return $errors;
	}
}

if (!function_exists('sendCalcValidationErrors')) {
	/**
	 * Отдаёт JSON с ошибками валидации и завершает выполнение.
	 */
	function sendCalcValidationErrors(array $errors)
	{
		echo json_encode([
			"success" => false,
			"errors" => $errors,
			"message" => "Не заполнено или заполнено некорректно: <br>" . implode('<br>', array_values($errors)),
		]);
		die();
	}
}

if (!function_exists('getCalcTkpLink')) {
	/**
	 * Собирает абсолютную ссылку на страницу ТКП по ID элемента.
	 */
	function getCalcTkpLink($id)
	{
		$detailUrl = '';

		$res = CIBlockElement::GetByID($id);
		if ($arItem = $res->GetNext()) {
			$detailUrl = $arItem["DETAIL_PAGE_URL"];
		}

		if ($detailUrl === '') {
			$detailUrl = '/';
		}

		$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

		return $protocol . '://' . $_SERVER['HTTP_HOST'] . $detailUrl;
	}
}

if (!function_exists('sendCalcTkpEmail')) {
	/**
	 * Отправка письма со ссылкой на ТКП.
	 * Событие CALC_TKP_SEND — общее для всех калькуляторов, тема передаётся из вызывающего файла.
	 */
	function sendCalcTkpEmail($id, $name, $email, $link, $subject, $template)
	{
		if ($email === '') {
			return false;
		}

		CEvent::Send($template, SITE_ID, [
			"ID" => $id,
			"NAME" => $name,
			"EMAIL" => $email,
			"LINK" => $link,
			"SUBJECT" => $subject,
		]);

		return true;
	}
}
