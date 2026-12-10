<?php

namespace App\Modules\Finance\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class QuotationPdf
{
    public function available(): bool
    {
        return PHP_OS_FAMILY === 'Darwin' && is_executable(config('quotations.pdf_tool')) && is_executable(config('quotations.chrome')) && is_executable(config('quotations.node'));
    }

    public function inspect(string $path): array
    {
        return $this->tool(['command' => 'inspect', 'input' => $path]);
    }

    public function tool(array $input): array
    {
        abort_unless($this->available(), 503, 'The approved local PDF runtime is unavailable.');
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

    public function native(array $snapshot, string $output): void
    {
        abort_unless($this->available(), 503, 'The approved local PDF runtime is unavailable.');
        $this->renderHtml(view('quotations.document', ['q' => $snapshot])->render(), $output);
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
