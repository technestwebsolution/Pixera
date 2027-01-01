<?php

use Symfony\Component\Process\ExecutableFinder;

$finder = new ExecutableFinder;
$windows = PHP_OS_FAMILY === 'Windows';
$programFiles = getenv('ProgramFiles') ?: 'C:/Program Files';

return [
    'enabled' => (bool) env('PIXERA_QUOTATIONS_ENABLED', false),
    'max_upload_kb' => 10240,
    'max_pages' => 30,
    'pdf_tool' => storage_path('app/private/quotation-tools/pdfkit'),
    'chrome' => env('PIXERA_QUOTATIONS_CHROME', $windows
        ? $programFiles.'/Google/Chrome/Application/chrome.exe'
        : '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'),
    'node' => env('PIXERA_QUOTATIONS_NODE', $finder->find('node', null, $windows ? [$programFiles.'/nodejs'] : []) ?? ''),
    'pdf_text' => env('PIXERA_QUOTATIONS_PDFTEXT', $windows ? $finder->find('pdftotext', null, [$programFiles.'/Git/mingw64/bin']) ?? '' : ''),
    'timeout' => 45,
];
