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

$current_id = isset($_POST['current-id']) ? $_POST['current-id'] : 0;
$aditionally = isset($_POST['aditionally']) ? str_replace('"', "'", $_POST['aditionally']) : '';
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
$volume = ceil($volume/100)*100;

if($current_id > 0) {
	echo '<div class="calc_form_desc">Чтобы получить на Ваш e-mail расчет и подбор С ЦЕНАМИ на подобранное оборудование, внесите контактную информацию.</div>
	<div id="calc1Send_message"></div>
	<form id="calc1Send" method="post">
		<input type="hidden" name="fld-id" value="'.$current_id.'">
		<input type="hidden" name="aditionally" value="'.$aditionally.'">
		<div class="input_row">
			<div class="input_form">
				<input class="input" type="text" name="name" placeholder="ФИО*">
			</div>
			<div class="input_form">
				<select name="feedback" class="input js_ajax_select">
					<option value="1" selected="">Предоставить контакты Вашего персонального эксперта по подбору для возможности самостоятельной связи и консультации</option>
					<option value="2">Прошу связаться со мной для персональной консультации и подбору по текущему проекту</option>
					<option value="3">Персональный консультант не потребуется</option>
				</select>
			</div>
			<div class="input_form">
				<input class="calc-fld input" type="text" name="email" placeholder="Email*">
			</div>
			<div class="input_form">
				<input class="input" type="text" name="phone" placeholder="Телефон*">
			</div>
			<div class="input_form">
				<input class="input" type="text" name="organization" placeholder="Организация*">
			</div>
			<div class="input_form">
				<select name="type_organization" class="input js_ajax_select" placeholder="Выберите тип Организации">
					<option value="" disabled selected>Выберите тип Организации</option>
					<option value="1">Проектная</option>
					<option value="2">Смежный Производитель (использую водонагреватель в составе своей продукции)</option>
					<option value="3">Генподрядчик</option>
					<option value="4">Субподрядчик (монтажная)</option>
					<option value="5">Торговая</option>
					<option value="6">Конечный пользователь</option>
				</select>
			</div>
			<div class="input_form">
				<input class="input" type="text" name="object" placeholder="Название объекта">
			</div>
			<div class="input_form">
				<input class="input" type="text" name="adress" placeholder="Адрес объекта">
			</div>
		</div>
		<div class="input_form">
			<textarea class="input" name="comment" rows="4" placeholder="Опишите Вашу задачу, если Вам требуется консультация или помощь в подборе."></textarea>
		</div>
		<div class="input_form">
			<button type="submit" class="btn btn-blue btn-file" name="submit">Скачать расчет в PDF</button>
		</div>
	</form>';
} else {
	echo '<div><p>Не удалось подобрать водонагреватель по Вашим параметрам. Напишите нам в чат или по адресу <a href="mailto:zakaz@example.com">zakaz@example.com</a></p></div>';
}
exit;
?>