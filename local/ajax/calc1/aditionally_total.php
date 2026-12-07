<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");
header('Content-Type: text/html; charset=utf-8');
use Bitrix\Main\Loader;
use Bitrix\Catalog\ProductTable;
CModule::IncludeModule('catalog');

// Проверяем, что пришел POST-запрос
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	echo '<div><p>Не удалось подобрать водонагреватель по Вашим параметрам. Напишите нам в чат или по адресу <a href="mailto:zakaz@example.com">zakaz@example.com</a></p></div>';
	exit;
}
$input = file_get_contents('php://input');
$aditionally = json_decode($input, true);
$total = 0;
$currency = "RUB";
foreach ($aditionally as $item) {
	$item_id = intval($item['id']);
	$item_count = intval($item['count']);
	$arPrice = CPrice::GetBasePrice($item_id);
	$total += $item_count*$arPrice['PRICE'];
	$currency = $arPrice['CURRENCY'];
}
if($total > 0) {
	$nds = $total/1.22*0.22;
	echo '<div class="total">Итого <span>'.currencyFormat($total, $currency).'</span></div>';
	echo '<div class="nds">В том числе НДС, 22%: <span>'.currencyFormat($nds, $currency).'</span></div>';
} else {
	echo '';
}
exit;
?>