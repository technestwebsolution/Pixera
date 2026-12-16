<?php

/** Existing follow-ups keep their original date and have no time until one is supplied. */
return <<<'SQL'
ALTER TABLE public.crm_lead_follow_ups ADD COLUMN due_time time(0) without time zone;
SQL;
