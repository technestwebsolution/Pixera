<?php

/** Additive Tasks persistence in each dedicated agency database. */
return <<<'SQL'
CREATE TABLE workforce_tasks (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, event_id uuid, assigned_membership_id uuid NOT NULL,
 title varchar(200) NOT NULL, description text NOT NULL,
 priority varchar(16) NOT NULL CHECK(priority IN ('low','normal','high','urgent')),
 deadline date NOT NULL, status varchar(20) NOT NULL CHECK(status IN ('todo','in_progress','submitted','approved')),
 revision bigint NOT NULL CHECK(revision>0), request_key uuid NOT NULL, request_hash varchar(64) NOT NULL,
 created_by bigint NOT NULL, created_at timestamp NOT NULL, updated_at timestamp NOT NULL,
 UNIQUE(agency_id,id), UNIQUE(agency_id,request_key),
 FOREIGN KEY(agency_id,event_id) REFERENCES booking_projects(agency_id,id)
);
CREATE INDEX workforce_tasks_assigned ON workforce_tasks(agency_id,assigned_membership_id,deadline,id);
CREATE TABLE workforce_task_history (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, task_id uuid NOT NULL,
 action varchar(30) NOT NULL, from_status varchar(20), to_status varchar(20) NOT NULL,
 reason text, task_revision bigint NOT NULL, actor_user_id bigint NOT NULL, created_at timestamp NOT NULL,
 UNIQUE(agency_id,task_id,task_revision), FOREIGN KEY(agency_id,task_id) REFERENCES workforce_tasks(agency_id,id)
);
CREATE TABLE workforce_task_documents (
 id uuid PRIMARY KEY, agency_id uuid NOT NULL, task_id uuid NOT NULL, submission_round bigint NOT NULL,
 path text NOT NULL, mime varchar(100) NOT NULL, sha256 varchar(64) NOT NULL,
 created_by bigint NOT NULL, created_at timestamp NOT NULL,
 FOREIGN KEY(agency_id,task_id) REFERENCES workforce_tasks(agency_id,id)
);
SQL;
