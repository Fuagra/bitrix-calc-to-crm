<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");
header('Content-Type: application/json; charset=utf-8');

// Для отладки — можно включить
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

// Проверяем, что пришел POST-запрос
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['err' => true, 'msg' => 'Неверный метод запроса']);
    exit;
}
/***OLD CALC***
$qhT = isset($_POST['fld-rashod-za-period']) ? floatval($_POST['fld-rashod-za-period']) : 0;
$qhrh = isset($_POST['fld-max-rashod']) ? floatval($_POST['fld-max-rashod']) : 0;
$T = isset($_POST['fld-period']) ? floatval($_POST['fld-period']) : 0;
$tc = isset($_POST['fld-temp-cold']) ? floatval($_POST['fld-temp-cold']) : 0;
$th = isset($_POST['fld-temp-warm']) ? floatval($_POST['fld-temp-warm']) : 0;
$percent = isset($_POST['fld-circulation']) ? floatval($_POST['fld-circulation']/100) : 0.1;
$bar = isset($_POST['fld-bar']) ? floatval($_POST['fld-bar']) : 6;
$power = isset($_POST['fld-moshnost']) ? floatval($_POST['fld-moshnost']) : 0;
$qhT_unit = isset($_POST['fld-rashod-za-period-unit']) ? $_POST['fld-rashod-za-period-unit'] : 0;
$qhrh_unit = isset($_POST['fld-max-rashod-unit']) ? $_POST['fld-max-rashod-unit'] : 0;

$Qht = $percent*1.16*$qhrh*($th-$tc);
$Qht_avg = $percent*1.16*$qhT*($th-$tc)*3;

$calc_avg = 1.16*$qhT*($th-$tc)+$Qht_avg;
$calc_max = 1.16*$qhrh*($th-$tc)+$Qht;

$Ksp = $power/$calc_avg;
$Kht = $calc_max/$calc_avg;
$fi = 1-$Ksp+($Kht-1)*pow($Ksp/$Kht, $Kht/($Kht-1));

$volume = $fi*$T*$calc_avg/(1.163*(65-$tc));
***OLD CALC***/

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

$response = [
	'err' => false,
	'data' => [
		'power' => round($power, 2),
		'volume' => round($volume, 2),
		'qcir' => round($qcir, 2),
		'qhT' => round($qhT, 2),
		'Qht_max' => round($Qht_max, 2),
		'k' => round($k, 2),

		'Qht_avg' => round($Qht_avg, 2),
		'calc_avg' => round($calc_avg, 2),
		'calc_max' => round($calc_max, 2),
		'Ksp' => round($Ksp, 2),
		'Kht' => round($Kht, 2),
		'fi' => round($fi, 2)
	]
];

// Отправляем JSON-ответ
echo json_encode($response);
exit;
?>