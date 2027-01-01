<?php

namespace App\Modules\Finance\Services;

use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Validation\Rule;

final class QuotationDefinition
{
    public static function normalize(array $definition): array
    {
        foreach (['package_price', 'discount', 'tax_rate'] as $key) {
            if (isset($definition[$key])) {
                $definition[$key] = self::decimalInput($definition[$key]);
            }
        }
        if (is_array($definition['services'] ?? null)) {
            foreach ($definition['services'] as $index => $row) {
                foreach (['quantity', 'rate'] as $key) {
                    if (is_array($row) && isset($row[$key])) {
                        $definition['services'][$index][$key] = self::decimalInput($row[$key]);
                    }
                }
            }
        }

        return $definition;
    }

    private static function decimalInput(mixed $value): mixed
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (! is_string($value)) {
            return $value;
        }
        $value = trim($value);
        if (preg_match('/\A(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]{1,2}(?:,[0-9]{2})+,[0-9]{3})(?:\.[0-9]+)?\z/', $value)) {
            return str_replace(',', '', $value);
        }

        return $value === '' ? null : $value;
    }

    public static function rules(): array
    {
        $amount = ['string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/'];
        $decimal = ['required', ...$amount];
        $line = ['required_if:definition.pricing_mode,lines', 'nullable'];

        return [
            'definition' => ['required', 'array:title,currency,event_name,event_date,issue_date,valid_until,location,pricing_mode,package_price,discount_mode,discount,tax_mode,tax_rate,services,deliverables,payment_mode,payments,terms,branding,pdf_mode,source_document_id,mappings,privacy_reviewed,financial_reviewed'],
            'definition.title' => ['required', 'string', 'max:180'], 'definition.currency' => ['required', Rule::in(AgencyPreferences::CURRENCIES)],
            'definition.event_name' => ['nullable', 'string', 'max:180'], 'definition.location' => ['nullable', 'string', 'max:250'],
            'definition.event_date' => ['nullable', 'date_format:Y-m-d'], 'definition.issue_date' => ['required', 'date_format:Y-m-d'], 'definition.valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:definition.issue_date'],
            'definition.pricing_mode' => ['required', Rule::in(['package', 'lines'])], 'definition.package_price' => $decimal, 'definition.discount_mode' => ['required', Rule::in(['fixed', 'percent'])], 'definition.discount' => $decimal, 'definition.tax_mode' => ['required', Rule::in(['inclusive', 'exclusive'])], 'definition.tax_rate' => $decimal,
            'definition.services' => ['present', 'array', 'max:100'], 'definition.services.*' => ['array:title,date,description,quantity,rate'], 'definition.services.*.title' => ['required', 'string', 'max:160'], 'definition.services.*.date' => ['nullable', 'date_format:Y-m-d'], 'definition.services.*.description' => ['nullable', 'string', 'max:1000'],
            'definition.services.*.quantity' => [...$line, 'string', 'regex:/\A[0-9]{1,3}(?:\.[0-9]{1,3})?\z/'],
            'definition.services.*.rate' => [...$line, ...$amount],
            'definition.deliverables' => ['present', 'array', 'max:50'], 'definition.deliverables.*' => ['array:heading,description,timeline'], 'definition.deliverables.*.heading' => ['required_with:definition.deliverables.*.description,definition.deliverables.*.timeline', 'nullable', 'string', 'max:160'], 'definition.deliverables.*.description' => ['nullable', 'string', 'max:3000'], 'definition.deliverables.*.timeline' => ['nullable', 'string', 'max:250'],
            'definition.terms' => ['present', 'array', 'max:60'], 'definition.terms.*' => ['required', 'string', 'max:2000'],
            'definition.branding' => ['required', 'array:cover_title,greeting,intro,about,color,font'], 'definition.branding.cover_title' => ['nullable', 'string', 'max:180'], 'definition.branding.greeting' => ['nullable', 'string', 'max:300'], 'definition.branding.intro' => ['nullable', 'string', 'max:3000'], 'definition.branding.about' => ['nullable', 'string', 'max:6000'], 'definition.branding.color' => ['nullable', 'regex:/\A#[a-fA-F0-9]{6}\z/'], 'definition.branding.font' => ['nullable', Rule::in(['Arial', 'Georgia'])],
            'definition.pdf_mode' => ['required', Rule::in(['native', 'mapped', 'attachment'])], 'definition.source_document_id' => ['nullable', 'uuid'], 'definition.privacy_reviewed' => ['sometimes', 'boolean'], 'definition.financial_reviewed' => ['sometimes', 'boolean'],
            'definition.mappings' => ['present', 'array', 'max:100'], 'definition.mappings.*' => ['array:page,x,y,width,height,property,font,font_size,color,align,fit,multiline,custom_text'],
            'definition.mappings.*.page' => ['required', 'integer', 'between:1,30'],
            'definition.mappings.*.x' => ['required', 'numeric', 'between:0,1'], 'definition.mappings.*.y' => ['required', 'numeric', 'between:0,1'], 'definition.mappings.*.width' => ['required', 'numeric', 'gt:0', 'max:1'], 'definition.mappings.*.height' => ['required', 'numeric', 'gt:0', 'max:1'],
            'definition.mappings.*.property' => ['required', 'string', 'regex:/\A(?:client\.(?:name|phone|email)|title|event_date|valid_until|number|package_price|subtotal|discount|tax|total|amount_words|services\.[0-9]{1,2}\.(?:quantity|rate|amount|description)|deliverables|terms|custom_text)\z/'],
            'definition.mappings.*.font' => ['required', Rule::in(['Helvetica', 'Times-Roman', 'Courier'])], 'definition.mappings.*.font_size' => ['required', 'numeric', 'between:6,48'], 'definition.mappings.*.color' => ['required', 'regex:/\A#[a-fA-F0-9]{6}\z/'], 'definition.mappings.*.align' => ['required', Rule::in(['left', 'center', 'right'])], 'definition.mappings.*.fit' => ['required', 'boolean'], 'definition.mappings.*.multiline' => ['required', 'boolean'], 'definition.mappings.*.custom_text' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
