<?php

/** Immutable additive Payments schema, shared with isolated bootstrap tests. */
return <<<'SQL'
CREATE TABLE finance_payment_obligations (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, event_id uuid NOT NULL, client_id uuid NOT NULL,
 currency varchar(3) NOT NULL, amount_minor bigint NOT NULL CHECK(amount_minor >= 0 AND amount_minor <= 99999999999),
 event_title varchar(200) NOT NULL, event_number varchar(64), event_date date, client_name varchar(150) NOT NULL,
 snapshot text NOT NULL, committed_at timestamp NOT NULL,
 UNIQUE(agency_id,id), UNIQUE(agency_id,event_id),
 FOREIGN KEY(agency_id,event_id) REFERENCES booking_projects(agency_id,id),
 FOREIGN KEY(agency_id,client_id) REFERENCES crm_clients(agency_id,id)
);
CREATE INDEX finance_obligation_client ON finance_payment_obligations(agency_id,client_id,committed_at,id);
CREATE TABLE finance_payment_milestones (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, obligation_id uuid NOT NULL, position integer NOT NULL,
 label varchar(200) NOT NULL, due_date date, amount_minor bigint NOT NULL CHECK(amount_minor >= 0),
 UNIQUE(agency_id,id,obligation_id), UNIQUE(agency_id,obligation_id,position),
 FOREIGN KEY(agency_id,obligation_id) REFERENCES finance_payment_obligations(agency_id,id)
);
CREATE INDEX finance_milestone_due ON finance_payment_milestones(agency_id,due_date,obligation_id);
CREATE TABLE finance_payments (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, obligation_id uuid NOT NULL,
 kind varchar(16) NOT NULL CHECK(kind IN ('collection','refund','reversal')), amount_minor bigint NOT NULL CHECK(amount_minor > 0 AND amount_minor <= 99999999999),
 signed_minor bigint NOT NULL, currency varchar(3) NOT NULL, payment_date date NOT NULL,
 method varchar(24) NOT NULL CHECK(method IN ('cash','upi','bank_transfer','card','cheque','other')),
 source varchar(24) NOT NULL DEFAULT 'manual', provider_reference varchar(191), transaction_reference varchar(191),
 notes text, reason varchar(500), original_id uuid, operation_id uuid NOT NULL,
 request_key uuid NOT NULL, request_hash varchar(64) NOT NULL, created_by bigint NOT NULL, created_at timestamp NOT NULL,
 CHECK ((kind='collection' AND signed_minor=amount_minor) OR (kind IN ('refund','reversal') AND signed_minor=-amount_minor)),
 UNIQUE(agency_id,id), UNIQUE(agency_id,id,obligation_id), UNIQUE(agency_id,request_key),
 FOREIGN KEY(agency_id,obligation_id) REFERENCES finance_payment_obligations(agency_id,id),
 FOREIGN KEY(agency_id,original_id) REFERENCES finance_payments(agency_id,id)
);
CREATE INDEX finance_payment_reporting ON finance_payments(agency_id,payment_date,id);
CREATE INDEX finance_payment_parent ON finance_payments(agency_id,obligation_id,payment_date,id);
CREATE INDEX finance_payment_original ON finance_payments(agency_id,original_id);
CREATE TABLE finance_payment_allocations (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, payment_id uuid NOT NULL, obligation_id uuid NOT NULL, milestone_id uuid NOT NULL,
 amount_minor bigint NOT NULL CHECK(amount_minor <> 0),
 UNIQUE(agency_id,payment_id,milestone_id),
 FOREIGN KEY(agency_id,payment_id,obligation_id) REFERENCES finance_payments(agency_id,id,obligation_id),
 FOREIGN KEY(agency_id,milestone_id,obligation_id) REFERENCES finance_payment_milestones(agency_id,id,obligation_id)
);
CREATE INDEX finance_allocation_balance ON finance_payment_allocations(agency_id,obligation_id,milestone_id);
CREATE TABLE finance_payment_receipts (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, payment_id uuid NOT NULL, number varchar(32) NOT NULL,
 snapshot text NOT NULL, created_at timestamp NOT NULL, UNIQUE(agency_id,id), UNIQUE(agency_id,payment_id), UNIQUE(agency_id,number),
 FOREIGN KEY(agency_id,payment_id) REFERENCES finance_payments(agency_id,id)
);
CREATE TABLE finance_receipt_sequences (agency_id uuid PRIMARY KEY, next_number bigint NOT NULL CHECK(next_number>0));
CREATE TABLE finance_payment_documents (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, payment_id uuid NOT NULL, kind varchar(16) NOT NULL CHECK(kind IN ('proof','receipt')),
 path text NOT NULL, mime varchar(100) NOT NULL, size_bytes bigint NOT NULL, sha256 varchar(64) NOT NULL, created_at timestamp NOT NULL,
 UNIQUE(agency_id,payment_id,kind), FOREIGN KEY(agency_id,payment_id) REFERENCES finance_payments(agency_id,id)
);
CREATE TABLE finance_payment_outbox (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, event_key varchar(250) NOT NULL, event_name varchar(64) NOT NULL,
 payload text NOT NULL, occurred_at timestamp NOT NULL, UNIQUE(agency_id,event_key)
);
SQL;
