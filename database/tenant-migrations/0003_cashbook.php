<?php

/** Additive Cash Book expense history; client collections remain in the Payments ledger. */
return <<<'SQL'
CREATE TABLE finance_expenses (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, event_id uuid,
 kind varchar(16) NOT NULL CHECK(kind IN ('expense','reversal')),
 amount_minor bigint NOT NULL CHECK(amount_minor > 0 AND amount_minor <= 99999999999),
 signed_minor bigint NOT NULL, currency varchar(3) NOT NULL, expense_date date NOT NULL,
 method varchar(20) NOT NULL CHECK(method IN ('cash','upi','bank_transfer','card','cheque','other')),
 category varchar(40) NOT NULL, payee varchar(200) NOT NULL, notes text, reason varchar(500),
 original_id uuid, request_key uuid NOT NULL, request_hash varchar(64) NOT NULL,
 created_by bigint NOT NULL, created_at timestamp NOT NULL,
 UNIQUE(agency_id,id), UNIQUE(agency_id,request_key), UNIQUE(agency_id,original_id),
 CHECK((kind='expense' AND signed_minor=-amount_minor AND original_id IS NULL) OR (kind='reversal' AND signed_minor=amount_minor AND original_id IS NOT NULL)),
 FOREIGN KEY(agency_id,event_id) REFERENCES booking_projects(agency_id,id),
 FOREIGN KEY(agency_id,original_id) REFERENCES finance_expenses(agency_id,id)
);
CREATE INDEX finance_expense_date ON finance_expenses(agency_id,expense_date,id);
CREATE INDEX finance_expense_event ON finance_expenses(agency_id,event_id,expense_date);
CREATE TABLE finance_expense_documents (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, expense_id uuid NOT NULL,
 path text NOT NULL, mime varchar(100) NOT NULL, sha256 varchar(64) NOT NULL,
 created_by bigint NOT NULL, created_at timestamp NOT NULL,
 UNIQUE(agency_id,expense_id),
 FOREIGN KEY(agency_id,expense_id) REFERENCES finance_expenses(agency_id,id)
);
SQL;
