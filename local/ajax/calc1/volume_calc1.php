<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");
header('Content-Type: text/html; charset=utf-8');
use Bitrix\Main\Loader;
use Bitrix\Catalog\ProductTable;

// Проверяем, что пришел POST-запрос
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	echo '<div><p>Не удалось подобрать водонагреватель по Вашим параметрам. Напишите нам в чат или по адресу <a href="mailto:zakaz@example.com">zakaz@example.com</a></p></div>';
	exit;
}
function roundUpFromArray(float $x, array $arr): ?float {
	$greaterOrEqual = array_filter($arr, fn($n) => $n >= $x);

	if (empty($greaterOrEqual)) {
		return null;
	}

	return min($greaterOrEqual);
}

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
$volume = ceil($volume*1000);
$avg_volume = ceil($volume/100)*100;
$min_volume = $volume*0.9;
$max_volume = $volume*1.2;
$arPower = [1.5, 2, 3, 4, 4.5, 6, 9, 12, 15, 24.0, 27, 30, 36, 45, 60, 75, 90, 105, 120, 150, 180, 195, 210, 225];
$result_power = $power.'кВт';
$arResult = array();
$key = 1;
if (CModule::IncludeModule("iblock")):
	$dbItems = CIBlockElement::GetList (
		Array("PROPERTY_volume" => "DESC"),
		Array("IBLOCK_ID" => 7, "SECTION_ID" => array(1), "ACTIVE" => "Y", "INCLUDE_SUBSECTIONS" => "Y", "<=PROPERTY_volume" => $avg_volume),
		false,
		false,
		Array(
			'IBLOCK_ID',
			'ID',
			'NAME',
			'PROPERTY_VOLUME_LIST',
			'PROPERTY_volume',
			'PROPERTY_p_rab_bar'
		)
	);
	while($arItems = $dbItems->GetNext()){
		if($arItems['PROPERTY_VOLUME_LIST_VALUE'] && !$arItems['PROPERTY_VOLUME_VALUE']){
			$arItems['PROPERTY_VOLUME_VALUE'] = $arItems['PROPERTY_VOLUME_LIST_VALUE'];
		}
		if($avg_volume >= 200 && $avg_volume < 1000){
			if($arItems['PROPERTY_VOLUME_VALUE'] < 200){
				continue;
			}

		} else if ($avg_volume >= 1000 && $avg_volume < 3000){
			if($arItems['PROPERTY_VOLUME_VALUE'] < 500){
				continue;
			}
		} else if ($avg_volume >= 3000){
			if($arItems['PROPERTY_VOLUME_VALUE'] < 1000){
				continue;
			}
		}
		$raw_count = $volume / $arItems['PROPERTY_VOLUME_VALUE'];
		if($raw_count > 0){
			$count = null;
			$floor_count = floor($raw_count);
			$ceil_count = ceil($raw_count);
			if($floor_count > 0){
				$sum_check = $arItems['PROPERTY_VOLUME_VALUE'] * $floor_count;
				if($sum_check >= $min_volume && $sum_check <= $max_volume){
					$count = $floor_count;
				}
			}
			if($count === null){
				$sum_check = $arItems['PROPERTY_VOLUME_VALUE'] * $ceil_count;
				if($sum_check >= $min_volume && $sum_check <= $max_volume){
					$count = $ceil_count;
				}
			}
			if($count !== null){
				$sum_volume = $arItems['PROPERTY_VOLUME_VALUE']*$count;
				if(!isset($arResult[$arItems['PROPERTY_VOLUME_VALUE']])){
					$item_power = roundUpFromArray($power/$count, $arPower);
					if($item_power > 0){
						$item_power = $item_power.'кВт';
					} else {
						$item_power = $power/$count.'кВт';
					}
					$arResult[$arItems['PROPERTY_VOLUME_VALUE']] = '<tr>
						<td><button class="check-choose" data-volume="'.$arItems['PROPERTY_VOLUME_VALUE'].'"></button></td>
						<td>'.$key.'</td>
						<td>Водонагреватель электрического нагрева Номенклатура ЭВА-'.$arItems['PROPERTY_VOLUME_VALUE'].'л-'.$bar.'бар-'.$item_power.'</td>
						<td class="nowrap">'.$arItems['PROPERTY_VOLUME_VALUE'].' л</td>
						<td class="nowrap">'.$item_power.'</td>
						<td class="nowrap">'.getNumEnding($count, array($count.' штука', $count.' штуки', $count.' штук')).'</td>
					</tr>';
					$key++;
				}
			}
		}
	}
endif;
if(!empty($arResult)) {
	echo '<div class="calc_header"><div>Пожалуйста, выберите подходящий вариант для достижения суммарного объема <span>'.$avg_volume.' литров</span> и суммарной мощности <span>'.$result_power.':</span></div></div>';

	echo '<div class="table results"><table>
			<tbody>
				<tr class="table-firstrow">
					<th></th>
					<th>№</th>
					<th>Название</th>
					<th>Объем</th>
					<th>Мощность</th>
					<th>Количество</th>
				</tr>
			</tbody>';
	foreach($arResult as $result){
		echo $result;
	}
	echo '</table></div>';
} else {
	echo '<div class="calc_header"><div>Пожалуйста, выберите подходящий вариант для достижения суммарного объема <span>'.$avg_volume.' литров</span> и суммарной мощности <span>'.$result_power.':</span></div></div>';
	echo '<div class="table results"><p>Не удалось подобрать водонагреватель по Вашим параметрам. Напишите нам в чат или по адресу <a href="mailto:zakaz@example.com">zakaz@example.com</a></p></div>';
}
exit;
?>