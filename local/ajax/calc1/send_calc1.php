<?php
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");
require_once $_SERVER["DOCUMENT_ROOT"] . "/bitrix/php_interface/include/calc_helpers.php";
require_once $_SERVER["DOCUMENT_ROOT"] . "/bitrix/php_interface/include/b24_crm.php";
header('Content-Type: application/json; charset=utf-8');

use Bitrix\Main\Loader;
use Bitrix\Catalog\ProductTable;
CModule::IncludeModule('catalog');
Loader::includeModule('iblock');

global $USER;
$user_link = '';
$registered_user_id = 0;
$iblock_id = 20;


if (is_object($USER) && $USER->IsAuthorized()) {
	$registered_user_id = (int)$USER->GetID();
	$protocol = CMain::IsHTTPS() ? "https" : "http";
	$user_link = $protocol . "://" . $_SERVER["HTTP_HOST"] . "/bitrix/admin/user_edit.php?lang=ru&ID=" . $registered_user_id;
}
// --- Валидация (функции в /bitrix/php_interface/include/calc_helpers.php) ---
$errors = validateCalcContactFields();

if (!empty($errors)) {
	sendCalcValidationErrors($errors);
}

$name = getPostValue('name');
$organization = getPostValue('organization');
$phone = getPostValue('phone');
$email = getPostValue('email');
$object = getPostValue('object');
$adress = getPostValue('adress');
$comment = getPostValue('comment');

if($_POST['type_organization']){
	$typeOrganizationEnum = CIBlockPropertyEnum::GetList([], [
		"IBLOCK_ID" => $iblock_id,
		"CODE" => "TYPE_ORGANIZATION",
		"XML_ID" => $_POST['type_organization']
	])->Fetch();
	if($typeOrganizationEnum["ID"] > 0) {
		$type_organization = $typeOrganizationEnum["ID"];
	} else {
		$type_organization = 211;
	}
} else {
	$type_organization = 211;
}

if($_POST['feedback']){
	$feedbackEnum = CIBlockPropertyEnum::GetList([], [
		"IBLOCK_ID" => $iblock_id,
		"CODE" => "FEEDBACK",
		"XML_ID" => $_POST['feedback']
	])->Fetch();
	if($feedbackEnum["ID"] > 0) {
		$feedback = $feedbackEnum["ID"];
	} else {
		$feedback = 217;
	}
} else {
	$feedback = 217;
}

$current_volume = isset($_POST['current-volume']) ? $_POST['current-volume'] : 0;
$current_id = isset($_POST['fld-id']) ? $_POST['fld-id'] : 0;
$aditionally = isset($_POST['aditionally']) ? json_decode(str_replace("'", '"', $_POST['aditionally']), true) : [];
$qh = isset($_POST['fld-rashod-za-period']) ? floatval($_POST['fld-rashod-za-period']) : 0;
$qhrh = isset($_POST['fld-max-rashod']) ? floatval($_POST['fld-max-rashod']) : 0;
$T = isset($_POST['fld-period']) ? floatval($_POST['fld-period']) : 0;
$tc = isset($_POST['fld-temp-cold']) ? floatval($_POST['fld-temp-cold']) : 0;
$th = isset($_POST['fld-temp-warm']) ? floatval($_POST['fld-temp-warm']) : 0;
$bar = isset($_POST['fld-bar']) ? floatval($_POST['fld-bar']) : 6;
$power = isset($_POST['fld-moshnost']) ? floatval($_POST['fld-moshnost']) : 0;

$qhT = $qh/$T; //Средний часовой расход горячей воды
$percent = isset($_POST['fld-heatloss']) ? floatval($_POST['fld-heatloss']) : 0; //Теплопотери  в трубопроводах  по СП 30.13330.2020, п. 5.12

$Qht_max = $percent*1.16*$qhrh*($th-$tc); //Потери тепла в подающих и циркуляционных трубопроводах в течение часа максимального потребления
$k = calcN($percent, $qhrh, $qhT, $th, $tc, 10);
$Qht_avg = $percent * 1.16 * $qhT * ($th - $tc) * $k; //Потери тепла в подающих и циркуляционных трубопроводах в течение среднего часа

$calc_avg = 1.16*$qhT*($th-$tc)+$Qht_avg; //Средний часовой расход тепла на ГВС
$calc_max = 1.16*$qhrh*($th-$tc)+$Qht_max; //Максимальный часовой расход тепла на ГВС

$Ksp = $power/$calc_avg; //Коэффициент часовой неравномерности на нужды системы ГВС
$Kht = $calc_max/$calc_avg; // Коэффициент часовой неравномерности системой ГВС
// Относительная величина объема
$base1 = ($Kht != 0) ? $Ksp / $Kht : 0;
$exp1 = ($Kht != 1) ? $Kht / ($Kht - 1) : 0;
$pow1 = ($base1 > 0 && $exp1 != 0) ? pow($base1, $exp1) : 0;
$fi = ($Kht != 1) ? 1 - $Ksp + ($Kht - 1) * $pow1 : 0;

$volume = $fi*$T*$calc_avg/(1.163*(65-$tc));
$qcir = $Qht_max*859.845228/(3600*4.184*10);

$summ = 0;
$product_desc = '';
if($current_id){
	$productInfo = CCatalogSku::GetProductInfo($current_id);
	if (!empty($productInfo)) {
		$productId = (int)$productInfo['ID'];
		$productIblockId = (int)$productInfo['IBLOCK_ID'];
	} else {
		$productId = $current_id;
		$res = CIBlockElement::GetByID($current_id);
		if ($el = $res->GetNext()) {
			$productIblockId = (int)$el['IBLOCK_ID'];
		}
	}
	$current_volume = null;
	if (!empty($productIblockId)) {
		$propRes = CIBlockElement::GetProperty(
			$productIblockId,
			$productId,
			['sort' => 'asc'],
			['CODE' => 'VOLUME']
		);
		if ($prop = $propRes->Fetch()) {
			$current_volume = $prop['VALUE'];
		}
	}
	$count = 1;
	if($current_volume > 0){
		$raw_count = ceil($volume*1000) / $current_volume;
		$min_volume = ceil($volume*1000)*0.9;
		$max_volume = ceil($volume*1000)*1.2;
		if($raw_count > 0){
			$count = null;
			$floor_count = floor($raw_count);
			$ceil_count = ceil($raw_count);
			if($floor_count > 0){
				$sum_check = $current_volume * $floor_count;
				if($sum_check >= $min_volume && $sum_check <= $max_volume){
					$count = $floor_count;
				}
			}
			if($count === null){
				$sum_check = $current_volume * $ceil_count;
				if($sum_check >= $min_volume && $sum_check <= $max_volume){
					$count = $ceil_count;
				}
			}
		}
	}
	$dbProduct = CIBlockElement::GetList (
		Array("ID" => "DESC"),
		Array("ID" => $current_id, "ACTIVE" => "Y"),
		false,
		false,
		Array(
			'ID',
			'IBLOCK_ID',
			'NAME',
			'DETAIL_PAGE_URL',
			'CATALOG_PRICE_1',
			'PROPERTY_CML2_LINK'
		)
	);
	while($arProduct = $dbProduct->GetNext()){
		$product_desc = $arProduct['ID'] . ' - ' . $arProduct['NAME'] . ' - ' . $count . ' шт';
		$summ += floatval($count*$arProduct['CATALOG_PRICE_1']);
	}
}
$aditionally_ids = [];
$aditionally_desc_parts = [];
foreach ($aditionally as $item) {
	$item_id = intval($item['id']);
	$item_count = intval($item['count']);
	$aditionally_ids[] = $item_id;
	$dbEl = CIBlockElement::GetList(
		[],
		["ID" => $item_id, "ACTIVE" => "Y"],
		false,
		false,
		['ID', 'NAME', 'CATALOG_PRICE_1']
	);
	$arEl = $dbEl->GetNext();
	$item_name = $arEl ? $arEl['NAME'] : 'Неизвестный элемент';
	$aditionally_desc_parts[] = $item_id . ' - ' . $item_name . ' - ' . $item_count . ' шт';
	$summ += floatval($item_count * $arEl['CATALOG_PRICE_1']);
}

$number = getNextNumber($iblock_id);
$props = [
    "NUMBER"  => $number,
	"FIO"     => $name,
	"PHONE"   => $phone,
	"EMAIL"   => $email,
	"ORGANIZATION"   => $organization,
	"TYPE_ORGANIZATION"   => $type_organization,
	"OBJECT"   => $object,
	"ADRESS"   => $adress,
	"FEEDBACK"   => $feedback,
	"QH"     => $qh,
	"QHRH"    => $qhrh,
	"THOUR"   => $T,
	"TC"      => $tc,
	"TH"      => $th,
	"PERCENT" => $percent,
	"POWER"   => round($power, 2),
	"VOLUME"  => round($volume, 2),
	"BAR"     => $bar,
	"PRODUCT" => $current_id,
	"USER" => $registered_user_id,
	"ADITIONALLY" => $aditionally_ids,
	"ADITIONALLY_DESC" => [
		"VALUE" => [
			"TEXT" => implode("\n", $aditionally_desc_parts),
			"TYPE" => "text"
		],
		"DESCRIPTION" => ""
	],
	"SUMM" => $summ,
];

$el = new CIBlockElement;

$arLoadProductArray = [
	"IBLOCK_ID"      => $iblock_id,
	"NAME"           => "Заявка от " . date("d.m.Y H:i"),
	"ACTIVE"         => "Y",
	"ACTIVE_FROM" => ConvertTimeStamp(time(), 'SHORT'),
	"PREVIEW_TEXT" => $comment,
	"PREVIEW_TEXT_TYPE" => "text",
	"PROPERTY_VALUES"=> $props,
];

if ($id = $el->Add($arLoadProductArray)) {
	$fullLink = getCalcTkpLink($id);
	$name_id = 'В'.date('y').str_pad($number, 4, '0', STR_PAD_LEFT);

	// Тема письма — своя для каждого калькулятора
	$emailSubject = "Ваше техническое предложение по подбору бойлеров косвенного нагрева (расчёт №{$name_id})";

	sendCalcTkpEmail($name_id, $name, $email, $fullLink, $emailSubject, "CALC_TKP_SEND");
	b24CreateCalcLead([
		'CALCULATOR'   => 'Расчет промышленных водонагревателей по расходу (по СП СП.30.13330.2020)',
		'FORM_TYPE'    => 'КВ-1',
		'NUMBER'       => $name_id,
		'NAME'         => $name,
		'PHONE'        => $phone,
		'EMAIL'        => $email,
		'ORGANIZATION' => $organization,
		'ORG_ROLE'     => $_POST['type_organization'],
		'FEEDBACK'     => $_POST['feedback'],
		'OBJECT'       => $object,
		'ADDRESS'      => $adress,
		'COMMENT'      => $comment,
		'TKP_LINK'     => $fullLink,
		'USER_LINK'    => $user_link,
		'PRODUCT'      => $product_desc,
		'ADDITIONALLY' => implode("\n", $aditionally_desc_parts),
		'SUMM'         => $summ,
		'PAGE_URL'     => $_SERVER['HTTP_REFERER'] ?? '',
	]);
	echo json_encode([
		"success" => true,
		"id" => $id,
		"message" => "Заявка успешно отправлена!"
	]);
} else {
	echo json_encode([
		"success" => false,
		"message" => $el->LAST_ERROR
	]);
}
