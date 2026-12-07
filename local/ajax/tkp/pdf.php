<?php
// /tkp/pdf.php — генерация ТКП в PDF через Gotenberg и отдача на скачивание

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

if (!CModule::IncludeModule('iblock')) {
    http_response_code(500);
    exit('iblock module unavailable');
}

// 1. Валидация ID
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Bad request: id required');
}

// 2. URL страницы — берём штатный DETAIL_PAGE_URL. Битрикс сам подставит
//    правильный SECTION_CODE_PATH из элемента. Никаких хардкодов.
$row = CIBlockElement::GetList(
    [],
    ['ID' => $id],
    false,
    false,
    ['ID', 'IBLOCK_ID', 'DETAIL_PAGE_URL']
)->GetNext();

if (!$row || empty($row['DETAIL_PAGE_URL'])) {
    http_response_code(404);
    exit('Заявка не найдена');
}

$sep = str_contains($row['DETAIL_PAGE_URL'], '?') ? '&' : '?';
$pageUrl = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
         . $row['DETAIL_PAGE_URL']
         . $sep . 'pdf=1';

// 3. Запрос к Gotenberg
// Шапка/подвал отдаются файлами в multipart — Gotenberg резолвит
// относительные ссылки (logo.png) на остальные файлы запроса.
$gotenbergUrl = getenv('GOTENBERG_URL') ?: 'http://127.0.0.1:3333';
$ch = curl_init(rtrim($gotenbergUrl, '/') . '/forms/chromium/convert/url');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_POSTFIELDS     => [
        'url'             => $pageUrl,
        'paperWidth'      => '8.27',
        'paperHeight'     => '11.69',
        'marginTop'       => '0.95',
        'marginBottom'    => '0.85',
        'marginLeft'      => '0.4',
        'marginRight'     => '0.4',
        'printBackground' => 'true',
        'header'          => new CURLFile(__DIR__.'/header.html', 'text/html', 'header.html'),
        'footer'          => new CURLFile(__DIR__.'/footer.html', 'text/html', 'footer.html'),
        'logo'            => new CURLFile(__DIR__.'/logo.png', 'image/png', 'logo.png'),
    ],
]);

$pdf  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($pdf === false || $code !== 200) {
    http_response_code(502);
    exit('PDF generation failed: ' . htmlspecialchars($err ?: 'HTTP '.$code));
}

// 4. Отдаём из памяти — на диск ничего не пишем
$fname = 'КП_' . $id . '.pdf';
header('Content-Type: application/pdf');
header("Content-Disposition: attachment; filename=\"KP_{$id}.pdf\"; "
     . "filename*=UTF-8''" . rawurlencode($fname));
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store');
echo $pdf;
exit;