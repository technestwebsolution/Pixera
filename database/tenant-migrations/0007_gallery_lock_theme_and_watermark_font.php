<?php

/** Adds manual gallery lock, gallery theme configuration, and watermark text font style. */
return <<<'SQL'
ALTER TABLE public.galleries ADD COLUMN is_locked boolean NOT NULL DEFAULT false;
ALTER TABLE public.galleries ADD COLUMN theme jsonb;
ALTER TABLE public.agency_watermark_settings ADD COLUMN font_style character varying(32);
ALTER TABLE public.agency_watermark_settings ADD CONSTRAINT agency_watermark_settings_font_style_check CHECK ((font_style IS NULL) OR ((font_style)::text = ANY ((ARRAY['sans'::character varying, 'serif'::character varying, 'bold'::character varying, 'script'::character varying, 'mono'::character varying])::text[])));
SQL;
