<?php

namespace App\Modules\Finance\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class QuotationPdf
{
    public function available(): bool
    {
        return is_executable(config('quotations.chrome')) && is_executable(config('quotations.node'))
            && (PHP_OS_FAMILY === 'Windows' ? is_executable(config('quotations.pdf_text')) : $this->importsAvailable());
    }

    public function importsAvailable(): bool
    {
        return PHP_OS_FAMILY === 'Darwin' && is_executable(config('quotations.pdf_tool')) && is_executable('/usr/bin/sandbox-exec');
    }

    public function inspect(string $path): array
    {
        return $this->tool(['command' => 'inspect', 'input' => $path]);
    }

    public function tool(array $input): array
    {
        abort_unless($this->importsAvailable(), 503, 'Sandboxed PDF processing is unavailable.');
        $canonical = realpath($input['input']);
        abort_unless($canonical !== false && is_file($canonical), 422, 'PDF file is unavailable.');
        $input['input'] = $canonical;
        $dir = dirname($canonical);
        if (isset($input['output'])) {
            $parent = realpath(dirname($input['output']));
            abort_unless($parent === $dir, 422, 'PDF output must stay in its private document directory.');
            $input['output'] = $parent.'/'.basename($input['output']);
        }
        $profile = $this->sandboxProfile($dir, $input['output'] ?? null);
        $process = new Process(['/usr/bin/sandbox-exec', '-p', $profile, config('quotations.pdf_tool')], $dir);
        $process->setInput(json_encode($input));
        $process->setTimeout(config('quotations.timeout'));
        $process->run();
        $data = json_decode($process->getOutput(), true);
        abort_unless($process->isSuccessful(), 422, $data['error'] ?? 'Unsupported or unsafe PDF.');

        return $data ?? [];
    }

    public function sandboxProfile(string $directory, ?string $output = null): string
    {
        return '(version 1)(deny default)(allow file-read-metadata)(allow file-map-executable)(allow process*)(allow sysctl-read)(allow mach-lookup)(allow file-read* (literal "/") (subpath "/System") (subpath "/usr") (subpath "/Library") (subpath "/dev") (subpath "'.str_replace('"', '', $directory).'"))(allow file-read* (literal "'.config('quotations.pdf_tool').'"))(allow file-write* (literal "'.str_replace('"', '', $output ?? ($directory.'/.no-output')).'"))(deny network*)';
    }

    public function native(array $snapshot, string $output): array
    {
        $this->renderHtml(view('quotations.document', ['q' => $snapshot])->render(), $output);

        return $this->inspectGenerated($output);
    }

    /** Only for Pixera's own Chrome output. Uploaded PDFs always require the sandboxed inspector. */
    public function inspectGenerated(string $path): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return $this->inspect($path);
        }

        abort_unless($this->available() && is_file($path) && filesize($path) <= 104857600, 503);
        $pdf = file_get_contents($path);
        abort_unless(str_starts_with($pdf, '%PDF-') && str_ends_with(rtrim($pdf), '%%EOF'), 503);
        $count = preg_match_all('~/MediaBox\s*\[0 0 ([\d.]+) ([\d.]+)\]~', $pdf, $boxes, PREG_SET_ORDER);
        abort_unless($count && $count <= config('quotations.max_pages'), 422);
        $process = new Process([config('quotations.pdf_text'), '-enc', 'UTF-8', '-raw', $path, '-']);
        $process->setTimeout(config('quotations.timeout'));
        $process->run();
        $text = explode("\f", rtrim($process->getOutput(), "\r\n\f"));
        abort_unless($process->isSuccessful() && count($text) === $count, 503);
        $pages = [];
        foreach ($boxes as $index => [, $width, $height]) {
            abort_if(abs((float) $width - 595) > 2 || abs((float) $height - 842) > 2, 422);
            $pages[] = [
                'page' => $index + 1,
                'width' => (float) $width,
                'height' => (float) $height,
                'rotation' => 0,
                'text' => mb_substr(trim($text[$index]), 0, 12000),
            ];
        }

        return ['pages' => $pages, 'fields' => [], 'page_count' => $count, 'text_available' => trim(implode('', $text)) !== ''];
    }

    public function renderHtml(string $html, string $output): void
    {
        abort_unless($this->available(), 503, 'The approved local PDF runtime is unavailable.');
        $process = new Process([config('quotations.node'), base_path('scripts/quotations-render.mjs')]);
        $process->setInput(json_encode(['chrome' => config('quotations.chrome'), 'html' => $html, 'output' => $output]));
        $process->setTimeout(config('quotations.timeout'));
        $process->run();
        abort_unless($process->isSuccessful() && is_file($output), 503, 'PDF generation failed.');
    }

    public function directory(string $agency): string
    {
        $path = Storage::disk('local')->path('quotations/'.$agency);
        if (! is_dir($path)) {
            mkdir($path, 0700, true);
        }

        return $path;
    }

    public function mapped(string $source, array $fields, string $output, bool $draft = false): void
    {
        $this->tool(['command' => 'map', 'input' => $source, 'output' => $output, 'fields' => $fields, 'draft' => $draft]);
    }

    public function preview(string $source, int $page): string
    {
        $output = dirname($source).'/preview-'.Str::uuid().'.png';
        $this->tool(['command' => 'preview', 'input' => $source, 'output' => $output, 'page' => $page]);

        return $output;
    }
}
