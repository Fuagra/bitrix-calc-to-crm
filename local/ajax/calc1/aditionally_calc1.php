<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");
header('Content-Type: text/html; charset=utf-8');
use Bitrix\Main\Loader;
use Bitrix\Catalog\ProductTable;
use Bitrix\Highloadblock as HL;
CModule::IncludeModule('catalog');

// Проверяем, что пришел POST-запрос
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	echo '<div><p>Не удалось подобрать водонагреватель по Вашим параметрам. Напишите нам в чат или по адресу <a href="mailto:zakaz@example.com">zakaz@example.com</a></p></div>';
	exit;
}

$current_id = isset($_POST['current-id']) ? $_POST['current-id'] : 0;
$count = isset($_POST['current-count']) ? $_POST['current-count'] : 1;
$arResult = array();
if($current_id > 0) {
	$hlblock = HL\HighloadBlockTable::getById(21)->fetch();
	$entity = HL\HighloadBlockTable::compileEntity($hlblock);
	$entityClass = $entity->getDataClass();
	$arPowershun = [];
	$rsData = $entityClass::getList([
		'filter' => [],
		'select' => ['UF_XML_ID', 'UF_NAME'],
	]);
	while ($hlRow = $rsData->fetch()) {
		$arPowershun[$hlRow['UF_XML_ID']] = $hlRow['UF_NAME'];
	}
	$key = 1;
	$power = false;
	if (CModule::IncludeModule("iblock")):
		$dbItems = CIBlockElement::GetList (
			Array("PROPERTY_volume" => "DESC"),
			Array("ID" => $current_id),
			false,
			false,
			Array(
				'IBLOCK_ID',
				'ID',
				'NAME',
				'PROPERTY_aditionally',
				'PROPERTY_bar',
				'PROPERTY_power'
			)
		);
		while($arItems = $dbItems->GetNext()){
			$power = $arItems['PROPERTY_POWER_VALUE'];
			$productInfo = ProductTable::getById($arItems['ID'])->fetch();
			$productID = $arItems['ID'];
			if ($productInfo['TYPE'] == \Bitrix\Catalog\ProductTable::TYPE_OFFER) {
				$dbOffer = CIBlockElement::GetProperty($arItems['IBLOCK_ID'], $arItems['ID'], "sort", "asc", array("CODE" => "CML2_LINK"));
				if ($arOffer = $dbOffer->Fetch()) {
					$productID = $arOffer["VALUE"];
				}
			}
			$aditionally = array();
			if($power > 4){
				$dbShkafy = CIBlockElement::GetList (
					Array("ID" => "DESC"),
					Array("IBLOCK_ID" => 13, "ACTIVE" => "Y", "SECTION_CODE" => 'shkafy'),
					false,
					false,
					Array(
						'ID',
						'NAME',
						'PROPERTY_powershun'
					)
				);
				while($arShkafy = $dbShkafy->GetNext()){
					$aditionally[] = $arShkafy["ID"];
				}
			}
			$dbAditionally = CIBlockElement::GetProperty(7, $productID, "sort", "asc", array("CODE" => "aditionally"));
			while ($arAditionally = $dbAditionally->GetNext()) {
				if($arAditionally["VALUE"]){
					$aditionally[] = $arAditionally["VALUE"];
				}
			}
			if(is_array($aditionally) && !empty($aditionally)){
				$dbAdProduct = CIBlockElement::GetList (
					Array("ID" => "DESC"),
					Array("IBLOCK_ID" => 13, "ID" => $aditionally, "ACTIVE" => "Y"), /*, "PROPERTY_bar_h" => $arItems['PROPERTY_BAR_VALUE']*/
					false,
					false,
					Array(
						'ID',
						'NAME',
						'IBLOCK_SECTION_ID',
						'DETAIL_PAGE_URL',
						'CATALOG_PRICE_1',
						'PROPERTY_powershun'
					)
				);
				while($arAdProduct = $dbAdProduct->GetNext()){
					if($arAdProduct['PROPERTY_POWERSHUN_VALUE'] && $power != false){
						if($arPowershun[$arAdProduct['PROPERTY_POWERSHUN_VALUE']] != $power.'кВт'){
							continue;
						}
					} else {
						if($arAdProduct['IBLOCK_SECTION_ID'] == 30){
							continue;
						}
					}
					$arResult[$arAdProduct['ID']] = '<tr>
						<td><button class="check-choose multiple" data-aditionally="'.$arAdProduct['ID'].'"></button></td>
						<td>'.$key.'</td>
						<td><a href="'.$arAdProduct['DETAIL_PAGE_URL'].'" target="_blank">'.$arAdProduct['NAME'].'</a></td>
						<td class="nowrap">
							<div class="quantity_block">
								<a href="javascript:void(0)" class="minus disabled">-</a>
									<input type="text" name="QUANTITY" value="'.$count.'"/>
								<a href="javascript:void(0)" class="plus">+</a>
							</div>
						</td>
						<td class="nowrap">'.$arAdProduct['CATALOG_PRICE_1'].'</td>
					</tr>';
					$key++;
				}
			}
		}
	endif;
}
if(!empty($arResult) && $productID > 0) {
	$res = CIBlockElement::GetByID($productID);
	if($ar_res = $res->GetNext()){
		echo '<div class="calc_header"><div>Пожалуйста, выберите дополнительную комплектацию к '.$ar_res['NAME'].':</div></div>';
	}
	echo '<div class="table table-2 results"><table>
			<tbody>
				<tr class="table-firstrow">
					<th></th>
					<th>№</th>
					<th>Наименование</th>
					<th>Кол-во, штук</th>
					<th>Сумма с НДС, ₽</th>
				</tr>
			</tbody>';
	foreach($arResult as $result){
		echo $result;
	}
	echo '</table></div>';
	echo '<div id="total_aditionall" class="total_block"></div>';
} else {
	echo '<div class="empty_block"></div>';
}
exit;
?>