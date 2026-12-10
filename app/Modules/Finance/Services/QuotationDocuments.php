<?php

namespace App\Modules\Finance\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class QuotationDocuments
{
    public function __construct(private QuotationPdf $pdf, private QuotationAccess $access) {}

    public function find(MemberContext $actor, string $id): object
    {
        return DB::table('finance_quote_documents')->where('agency_id', $actor->agencyReference)->where('id', $id)->firstOrFail();
    }

    public function path(object $row): string
    {
        return Storage::disk('local')->path($row->path);
    }

    public function metadata(object $row): array
    {
        return ['id' => $row->id, 'kind' => $row->kind, 'filename' => $row->filename, 'sha256' => $row->sha256, 'bytes' => $row->bytes, 'page_count' => $row->pages, 'inspection' => json_decode($row->inspection ?? 'null', true), 'status' => ! empty(json_decode($row->inspection ?? '{}', true)['review_revision']) ? 'reviewed' : 'ready_for_review', 'created_at' => $row->created_at];
    }

    private function record(MemberContext $actor, string $id, string $path, string $name, string $kind, array $inspection): object
    {
        $relative = 'quotations/'.$actor->agencyReference.'/'.basename($path);
        DB::table('finance_quote_documents')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'kind' => $kind, 'filename' => $name, 'path' => $relative, 'sha256' => hash_file('sha256', $path), 'bytes' => filesize($path), 'pages' => $inspection['page_count'], 'inspection' => json_encode($inspection), 'created_by' => $actor->principalReference, 'created_at' => now('UTC')]);

        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(static function () use ($path): void {
                @unlink($path);
            });
        }

        return $this->find($actor, $id);
    }

    public function upload(MemberContext $actor, UploadedFile $file): array
    {
        $this->access->authorize($actor, 'quotations.import');
        $id = (string) Str::uuid();
        $path = $this->pdf->directory($actor->agencyReference).'/'.$id.'.pdf';
        abort_unless(str_starts_with(file_get_contents($file->getRealPath(), false, null, 0, 8), '%PDF-'), 422, 'Upload a PDF document.');
        $file->move(dirname($path), basename($path));
        chmod($path, 0600);
        try {
            $inspection = $this->pdf->inspect($path);
            abort_if($inspection['page_count'] > config('quotations.max_pages'), 422, 'PDF exceeds the page limit.');
            $inspection['suggestions'] = $this->suggestions($inspection);

            return $this->access->run($actor, 'quotations.import', function () use ($actor, $id, $path, $file, $inspection) {
                $row = $this->record($actor, $id, $path, mb_substr(preg_replace('/[\x00-\x1f\x7f]/', '', basename($file->getClientOriginalName())), 0, 180), 'original', $inspection);
                $this->access->audit($actor, 'pdf_imported', $id);

                return $this->metadata($row);
            });
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    private function suggestions(array $inspection): array
    {
        $labels = ['client_name' => '(?:Client|Customer)', 'phone' => '(?:Phone|Telephone|Mobile)', 'email' => 'Email', 'title' => 'Quotation', 'event_name' => '(?:Event|Event title)', 'event_date' => 'Event date', 'issue_date' => '(?:Issue date|Quotation date)', 'valid_until' => '(?:Valid until|Validity date)', 'services' => '(?:Services|Days)', 'crew' => '(?:Crew|Crew requirements)', 'quantity' => '(?:Quantity|Qty)', 'rate' => 'Rate', 'package_price' => '(?:Package price|Package)', 'discount' => 'Discount', 'tax_rate' => '(?:Tax rate|GST rate)', 'subtotal' => 'Subtotal', 'total' => '(?:Grand total|Total)', 'deliverables' => 'Deliverables', 'payments' => '(?:Payment schedule|Instalments)', 'terms' => '(?:Terms|Terms and conditions)', 'about' => 'About us'];
        $out = [];
        foreach ($inspection['pages'] as $page) {
            if (preg_match('/\b(INR|USD|GBP|EUR|AED|CAD|AUD|JPY|SGD|CHF|NZD|ZAR)\b/', $page['text'], $currency)) {
                $out[] = ['field' => 'currency', 'value' => $currency[1], 'page' => $page['page'], 'certainty' => 'review required'];
            } elseif (str_contains($page['text'], '₹')) {
                $out[] = ['field' => 'currency', 'value' => 'INR', 'page' => $page['page'], 'certainty' => 'review required'];
            }
            foreach ($labels as $field => $label) {
                if (preg_match('/'.$label.'\s*:\s*([^\r\n]+)/iu', $page['text'], $match)) {
                    $out[] = ['field' => $field, 'value' => mb_substr(trim($match[1]), 0, 3000), 'page' => $page['page'], 'certainty' => 'review required'];
                }
            }
            if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $page['text'], $match)) {
                $out[] = ['field' => 'email', 'value' => $match[0], 'page' => $page['page'], 'certainty' => 'review required'];
            }
        }

        return $out;
    }

    public function review(MemberContext $actor, string $id, array $input): array
    {
        return $this->access->run($actor, 'quotations.import', function () use ($actor, $id, $input) {
            $row = $this->find($actor, $id);
            abort_unless($row->kind === 'original', 422);
            $inspection = json_decode($row->inspection, true);
            $revision = $inspection['review_revision'] ?? 0;
            abort_unless($revision === (int) $input['expected_revision'], 409, 'This import review changed. Reload before confirming.');
            $inspection['review_revision'] = $revision + 1;
            $inspection['reviewed_values'] = $input['review_values'];
            DB::table('finance_quote_documents')->where('agency_id', $actor->agencyReference)->where('id', $id)->update(['inspection' => json_encode($inspection)]);
            $this->access->audit($actor, 'pdf_reviewed', $id, ['revision' => $revision + 1]);

            return $this->metadata($this->find($actor, $id));
        });
    }

    public function generate(MemberContext $actor, array $snapshot): object
    {
        $this->access->authorize($actor, 'quotations.pdf');
        $id = (string) Str::uuid();
        $path = $this->pdf->directory($actor->agencyReference).'/'.$id.'.pdf';
        $d = $snapshot['definition'];
        try {
            if ($d['pdf_mode'] === 'native') {
                $this->pdf->native($snapshot, $path);
            } else {
                $source = $this->find($actor, $d['source_document_id']);
                $this->access->authorize($actor, 'quotations.import');
                abort_unless(in_array($source->kind, ['original', 'template'], true), 422);
                if ($d['pdf_mode'] === 'attachment') {
                    copy($this->path($source), $path);
                } else {
                    $this->pdf->mapped($this->path($source), $this->mappedFields($snapshot, json_decode($source->inspection, true)), $path, ($snapshot['status'] ?? 'draft') === 'draft');
                }
            }
            $inspection = $this->pdf->inspect($path);
            $this->access->authorize($actor, 'quotations.pdf');
            $row = $this->record($actor, $id, $path, $snapshot['number'].'-r'.($snapshot['version'] ?? 0).'.pdf', 'generated', $inspection);
            $this->access->audit($actor, 'pdf_generated', $snapshot['id']);

            return $row;
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    public function blankTemplate(MemberContext $actor, string $sourceId, array $definition): string
    {
        $source = $this->find($actor, $sourceId);
        $id = (string) Str::uuid();
        $path = $this->pdf->directory($actor->agencyReference).'/'.$id.'.pdf';
        $snapshot = ['definition' => $definition, 'totals' => app(QuotationCalculator::class)->calculate($definition), 'number' => ''];
        $fields = array_map(fn ($f) => array_replace($f, ['value' => '']), $this->mappedFields($snapshot, json_decode($source->inspection, true)));
        try {
            $this->pdf->mapped($this->path($source), $fields, $path);
            $inspection = $this->pdf->inspect($path);
            $this->record($actor, $id, $path, 'blank-template.pdf', 'template', $inspection);

            return $id;
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    public function mappedFields(array $snapshot, array $inspection): array
    {
        $d = $snapshot['definition'];
        $t = $snapshot['totals'];
        $money = fn ($v) => QuotationMoney::format((int) $v, $d['currency']);
        $values = ['title' => $d['title'], 'event_date' => $d['event_date'] ?? '', 'valid_until' => $d['valid_until'] ?? '', 'number' => $snapshot['number'], 'package_price' => $money($t['subtotal_minor']), 'subtotal' => $money($t['subtotal_minor']), 'discount' => $money($t['discount_minor']), 'tax' => $money($t['tax_minor']), 'total' => $money($t['total_minor']), 'amount_words' => $t['amount_words'], 'terms' => implode("\n", $d['terms']), 'deliverables' => implode("\n", array_map(fn ($r) => $r['heading'].': '.($r['description'] ?? ''), $d['deliverables']))];
        foreach (['name', 'phone', 'email'] as $k) {
            $values['client.'.$k] = $snapshot['client'][$k] ?? $snapshot['lead'][$k] ?? '';
        }
        foreach ($d['services'] as $i => $row) {
            foreach (['quantity', 'rate', 'description'] as $k) {
                $values['services.'.$i.'.'.$k] = $row[$k] ?? '';
            }$values['services.'.$i.'.amount'] = $money($t['line_amounts'][$i]);
        }
        foreach ($t['instalments'] as $i => $amount) {
            $values['payments.'.$i.'.amount'] = $money($amount);
        }
        $fields = [];
        foreach ($d['mappings'] as $f) {
            abort_if($f['page'] > $inspection['page_count'] || $f['x'] + $f['width'] > 1.00001 || $f['y'] + $f['height'] > 1.00001, 422, 'Mapped region is outside its page.');
            abort_unless($f['property'] === 'custom_text' || array_key_exists($f['property'], $values), 422, 'Choose a populated quotation property.');
            $value = $f['property'] === 'custom_text' ? ($f['custom_text'] ?? '') : ($values[$f['property']] ?? '');
            abort_if(! $f['multiline'] && str_contains($value, "\n"), 422, 'Enable multiline for this mapped field.');
            $fields[] = $f + ['rect' => [$f['x'], $f['y'], $f['width'], $f['height']], 'value' => $value];
        }

        return $fields;
    }
}
