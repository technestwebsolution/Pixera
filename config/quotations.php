<?php

use Symfony\Component\Process\ExecutableFinder;

return ['enabled' => (bool) env('PIXERA_QUOTATIONS_ENABLED', false), 'max_upload_kb' => 10240, 'max_pages' => 30, 'pdf_tool' => storage_path('app/private/quotation-tools/pdfkit'), 'chrome' => '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', 'node' => env('PIXERA_QUOTATIONS_NODE', (new ExecutableFinder)->find('node') ?? ''), 'timeout' => 45];
