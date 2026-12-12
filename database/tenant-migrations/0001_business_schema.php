<?php

/** Reviewed tenant schema; the SQL payload checksum is immutable after activation. */
return <<<'SQL'
--
-- PostgreSQL database dump
--



-- Dumped from database version 17.12 (Homebrew)
-- Dumped by pg_dump version 17.12 (Homebrew)

SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET xmloption = content;
SET client_min_messages = warning;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: agency_master_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.agency_master_items (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    category character varying(255) NOT NULL,
    name character varying(100) NOT NULL,
    normalized_name character varying(100) NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    archived_at timestamp(0) without time zone,
    revision integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT agency_master_items_category_check CHECK (((category)::text = ANY ((ARRAY['lead_sources'::character varying, 'teams'::character varying, 'crew_roles'::character varying, 'deliverable_types'::character varying, 'leave_types'::character varying])::text[]))),
    CONSTRAINT agency_master_items_revision_check CHECK ((revision >= 1)),
    CONSTRAINT master_items_order_check CHECK ((sort_order >= 0))
);


--
-- Name: agency_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.agency_settings (
    agency_id uuid NOT NULL,
    whatsapp_phone character varying(16),
    instagram_username character varying(30),
    client_brand_color character varying(7),
    short_description character varying(160),
    about_us text,
    cover_path character varying(255),
    show_deliverable_deadlines boolean,
    revision integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    shift_start time(0) without time zone,
    shift_end time(0) without time zone,
    office_location character varying(200),
    CONSTRAINT agency_settings_revision_check CHECK ((revision >= 1))
);


--
-- Name: agency_watermark_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.agency_watermark_settings (
    agency_id uuid NOT NULL,
    mode character varying(255) NOT NULL,
    text character varying(160),
    "position" character varying(255) NOT NULL,
    size_percent smallint NOT NULL,
    opacity_percent smallint NOT NULL,
    color character varying(255) NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT agency_watermark_settings_color_check CHECK (((color)::text = ANY ((ARRAY['white'::character varying, 'dark'::character varying])::text[]))),
    CONSTRAINT agency_watermark_settings_mode_check CHECK (((mode)::text = ANY ((ARRAY['text'::character varying, 'logo'::character varying])::text[]))),
    CONSTRAINT agency_watermark_settings_position_check CHECK ((("position")::text = ANY ((ARRAY['top-left'::character varying, 'top-right'::character varying, 'center'::character varying, 'bottom-left'::character varying, 'bottom-right'::character varying, 'repeated-diagonal'::character varying])::text[]))),
    CONSTRAINT agency_watermark_settings_revision_check CHECK ((revision >= 1)),
    CONSTRAINT watermark_percent_check CHECK ((((size_percent >= 1) AND (size_percent <= 100)) AND ((opacity_percent >= 1) AND (opacity_percent <= 100))))
);


--
-- Name: booking_assignments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_assignments (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    event_id uuid NOT NULL,
    membership_id uuid NOT NULL,
    role character varying(150) NOT NULL,
    removed_at timestamp(0) with time zone,
    created_by bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: booking_deliverables; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_deliverables (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    project_id uuid NOT NULL,
    event_id uuid,
    title character varying(200) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    due_date date,
    completed_at timestamp(0) with time zone,
    archived_at timestamp(0) with time zone,
    revision integer DEFAULT 1 NOT NULL,
    description text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    type character varying(150),
    responsible_id uuid,
    notes text
);


--
-- Name: booking_documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_documents (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    project_id uuid NOT NULL,
    label character varying(200) NOT NULL,
    path character varying(500) NOT NULL,
    mime character varying(100) NOT NULL,
    bytes bigint NOT NULL,
    checksum character varying(64) NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    archived_at timestamp(0) with time zone,
    created_by bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: booking_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_events (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    project_id uuid NOT NULL,
    title character varying(200) NOT NULL,
    status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    starts_at timestamp(0) with time zone,
    ends_at timestamp(0) with time zone,
    timezone character varying(64) NOT NULL,
    venue character varying(250),
    address text,
    instructions text,
    revision integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    event_type character varying(150),
    cancellation_reason text
);


--
-- Name: booking_notes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_notes (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    project_id uuid NOT NULL,
    author_id bigint NOT NULL,
    content text NOT NULL,
    archived_at timestamp(0) with time zone,
    revision integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: booking_projects; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_projects (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    number character varying(40) NOT NULL,
    title character varying(200) NOT NULL,
    client_id uuid,
    lead_id uuid,
    status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    start_date date,
    end_date date,
    location character varying(500),
    description text,
    currency character varying(3),
    agreed_value numeric(18,2),
    commercial_snapshot json,
    quotation_id uuid,
    quotation_revision integer,
    request_key uuid NOT NULL,
    request_hash character varying(64) NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    archived_at timestamp(0) with time zone,
    created_by bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    internal_notes text,
    cancellation_reason text,
    event_type character varying(150)
);


--
-- Name: booking_requirements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_requirements (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    event_id uuid NOT NULL,
    role character varying(150) NOT NULL,
    quantity smallint NOT NULL,
    instructions text
);


--
-- Name: booking_sequences; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.booking_sequences (
    agency_id uuid NOT NULL,
    year integer NOT NULL,
    last_number bigint DEFAULT '0'::bigint NOT NULL
);


--
-- Name: crm_client_activities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_client_activities (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    client_id uuid NOT NULL,
    actor_id bigint NOT NULL,
    event character varying(80) NOT NULL,
    created_at timestamp(0) with time zone NOT NULL
);


--
-- Name: crm_clients; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_clients (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    name character varying(150) NOT NULL,
    phone character varying(32),
    email character varying(254),
    city character varying(120),
    notes text,
    archived_at timestamp(0) with time zone,
    revision integer DEFAULT 1 NOT NULL,
    request_key uuid NOT NULL,
    request_hash character varying(64) NOT NULL,
    created_by bigint NOT NULL,
    updated_by bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: crm_lead_activities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_lead_activities (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    lead_id uuid NOT NULL,
    actor_id bigint NOT NULL,
    actor_name character varying(160) NOT NULL,
    event character varying(80) NOT NULL,
    message text,
    created_at timestamp(0) with time zone NOT NULL
);


--
-- Name: crm_lead_follow_ups; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_lead_follow_ups (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    lead_id uuid NOT NULL,
    due_date date NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    completion_note text,
    finished_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT crm_lead_follow_ups_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[])))
);


--
-- Name: crm_leads; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.crm_leads (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    request_key uuid NOT NULL,
    request_hash character varying(64) NOT NULL,
    name character varying(160) NOT NULL,
    phone character varying(32),
    email character varying(254),
    event_name character varying(200),
    event_date date,
    value_minor bigint,
    currency character varying(3),
    source_id uuid,
    source_name character varying(100),
    assigned_membership_id uuid,
    assigned_name character varying(160),
    stage character varying(255) DEFAULT 'new'::character varying NOT NULL,
    notes text,
    outcome_reason text,
    outcome_at timestamp(0) with time zone,
    archived_at timestamp(0) with time zone,
    revision integer DEFAULT 1 NOT NULL,
    created_by bigint NOT NULL,
    updated_by bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    client_id uuid,
    CONSTRAINT crm_lead_value_check CHECK ((((value_minor IS NULL) OR (value_minor >= 0)) AND ((value_minor IS NULL) OR (currency IS NOT NULL)) AND (revision >= 1))),
    CONSTRAINT crm_leads_stage_check CHECK (((stage)::text = ANY ((ARRAY['new'::character varying, 'contacted'::character varying, 'meeting'::character varying, 'quoted'::character varying, 'won'::character varying, 'lost'::character varying])::text[])))
);


--
-- Name: finance_quotations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quotations (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    client_id uuid,
    lead_id uuid,
    number character varying(32) NOT NULL,
    title character varying(180) NOT NULL,
    client_name character varying(180),
    contact_search character varying(512),
    currency character varying(3) NOT NULL,
    status character varying(16) DEFAULT 'draft'::character varying NOT NULL,
    event_date date,
    valid_until date,
    definition json NOT NULL,
    totals json NOT NULL,
    total_minor bigint NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    issued_version integer DEFAULT 0 NOT NULL,
    archived_at timestamp(0) with time zone,
    request_key uuid NOT NULL,
    request_hash character varying(64) NOT NULL,
    created_by bigint NOT NULL,
    updated_by bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: finance_quote_documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quote_documents (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    kind character varying(20) NOT NULL,
    filename character varying(180) NOT NULL,
    path character varying(255) NOT NULL,
    sha256 character varying(64) NOT NULL,
    bytes integer NOT NULL,
    pages integer NOT NULL,
    inspection json,
    created_by bigint NOT NULL,
    created_at timestamp(0) with time zone NOT NULL
);


--
-- Name: finance_quote_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quote_events (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    target_id uuid NOT NULL,
    actor_id bigint NOT NULL,
    actor_name character varying(160) NOT NULL,
    event character varying(80) NOT NULL,
    changes json NOT NULL,
    created_at timestamp(0) with time zone NOT NULL
);


--
-- Name: finance_quote_revisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quote_revisions (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    quotation_id uuid NOT NULL,
    version integer NOT NULL,
    snapshot json NOT NULL,
    document_id uuid NOT NULL,
    actor_id bigint NOT NULL,
    issued_at timestamp(0) with time zone NOT NULL
);


--
-- Name: finance_quote_sequences; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quote_sequences (
    agency_id uuid NOT NULL,
    year integer NOT NULL,
    next_number bigint NOT NULL
);


--
-- Name: finance_quote_template_versions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quote_template_versions (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    template_id uuid NOT NULL,
    version integer NOT NULL,
    definition json NOT NULL,
    actor_id bigint NOT NULL,
    created_at timestamp(0) with time zone NOT NULL
);


--
-- Name: finance_quote_templates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_quote_templates (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    name character varying(120) NOT NULL,
    kind character varying(12) NOT NULL,
    definition json NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    archived_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: tenant_business_audit_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tenant_business_audit_events (
    id uuid NOT NULL,
    agency_id uuid,
    actor_user_id bigint,
    event character varying(100) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    actor_kind character varying(30) DEFAULT 'user'::character varying NOT NULL,
    target_type character varying(80),
    target_reference character varying(128),
    changes json
);


--
-- Name: workforce_attendance; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workforce_attendance (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    membership_id uuid NOT NULL,
    local_date date NOT NULL,
    checked_in_at timestamp(0) with time zone NOT NULL,
    checked_out_at timestamp(0) with time zone,
    timezone character varying(100) NOT NULL,
    location character varying(200) NOT NULL,
    shift_start time(0) without time zone,
    shift_end time(0) without time zone
);


--
-- Name: workforce_holidays; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workforce_holidays (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    date date NOT NULL,
    name character varying(120) NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    archived_at timestamp(0) with time zone
);


--
-- Name: workforce_leave; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workforce_leave (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    membership_id uuid NOT NULL,
    from_date date NOT NULL,
    to_date date NOT NULL,
    leave_type_id uuid NOT NULL,
    leave_type character varying(100) NOT NULL,
    reason character varying(1000) NOT NULL,
    status character varying(255) NOT NULL,
    revision integer DEFAULT 1 NOT NULL,
    CONSTRAINT workforce_leave_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'approved'::character varying, 'rejected'::character varying, 'cancelled'::character varying])::text[])))
);


--
-- Name: agency_master_items agency_master_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.agency_master_items
    ADD CONSTRAINT agency_master_items_pkey PRIMARY KEY (id);


--
-- Name: agency_settings agency_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.agency_settings
    ADD CONSTRAINT agency_settings_pkey PRIMARY KEY (agency_id);


--
-- Name: agency_watermark_settings agency_watermark_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.agency_watermark_settings
    ADD CONSTRAINT agency_watermark_settings_pkey PRIMARY KEY (agency_id);


--
-- Name: booking_assignments booking_assignments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_assignments
    ADD CONSTRAINT booking_assignments_pkey PRIMARY KEY (id);


--
-- Name: booking_deliverables booking_deliverables_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_deliverables
    ADD CONSTRAINT booking_deliverables_pkey PRIMARY KEY (id);


--
-- Name: booking_documents booking_documents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_documents
    ADD CONSTRAINT booking_documents_pkey PRIMARY KEY (id);


--
-- Name: booking_events booking_event_parent_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_events
    ADD CONSTRAINT booking_event_parent_unique UNIQUE (agency_id, project_id, id);


--
-- Name: booking_events booking_events_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_events
    ADD CONSTRAINT booking_events_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: booking_events booking_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_events
    ADD CONSTRAINT booking_events_pkey PRIMARY KEY (id);


--
-- Name: booking_notes booking_notes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_notes
    ADD CONSTRAINT booking_notes_pkey PRIMARY KEY (id);


--
-- Name: booking_projects booking_projects_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: booking_projects booking_projects_agency_id_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_agency_id_number_unique UNIQUE (agency_id, number);


--
-- Name: booking_projects booking_projects_agency_id_request_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_agency_id_request_key_unique UNIQUE (agency_id, request_key);


--
-- Name: booking_projects booking_projects_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_pkey PRIMARY KEY (id);


--
-- Name: booking_projects booking_quotation_conversion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_quotation_conversion_unique UNIQUE (agency_id, quotation_id, quotation_revision);


--
-- Name: booking_requirements booking_requirements_agency_id_event_id_role_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_requirements
    ADD CONSTRAINT booking_requirements_agency_id_event_id_role_unique UNIQUE (agency_id, event_id, role);


--
-- Name: booking_requirements booking_requirements_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_requirements
    ADD CONSTRAINT booking_requirements_pkey PRIMARY KEY (id);


--
-- Name: booking_sequences booking_sequences_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_sequences
    ADD CONSTRAINT booking_sequences_pkey PRIMARY KEY (agency_id, year);


--
-- Name: crm_client_activities crm_client_activities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_client_activities
    ADD CONSTRAINT crm_client_activities_pkey PRIMARY KEY (id);


--
-- Name: crm_clients crm_clients_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_clients
    ADD CONSTRAINT crm_clients_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: crm_clients crm_clients_agency_id_request_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_clients
    ADD CONSTRAINT crm_clients_agency_id_request_key_unique UNIQUE (agency_id, request_key);


--
-- Name: crm_clients crm_clients_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_clients
    ADD CONSTRAINT crm_clients_pkey PRIMARY KEY (id);


--
-- Name: crm_lead_activities crm_lead_activities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_lead_activities
    ADD CONSTRAINT crm_lead_activities_pkey PRIMARY KEY (id);


--
-- Name: crm_lead_follow_ups crm_lead_follow_ups_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_lead_follow_ups
    ADD CONSTRAINT crm_lead_follow_ups_pkey PRIMARY KEY (id);


--
-- Name: crm_leads crm_leads_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_leads
    ADD CONSTRAINT crm_leads_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: crm_leads crm_leads_agency_id_request_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_leads
    ADD CONSTRAINT crm_leads_agency_id_request_key_unique UNIQUE (agency_id, request_key);


--
-- Name: crm_leads crm_leads_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_leads
    ADD CONSTRAINT crm_leads_pkey PRIMARY KEY (id);


--
-- Name: finance_quotations finance_quotations_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quotations
    ADD CONSTRAINT finance_quotations_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: finance_quotations finance_quotations_agency_id_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quotations
    ADD CONSTRAINT finance_quotations_agency_id_number_unique UNIQUE (agency_id, number);


--
-- Name: finance_quotations finance_quotations_agency_id_request_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quotations
    ADD CONSTRAINT finance_quotations_agency_id_request_key_unique UNIQUE (agency_id, request_key);


--
-- Name: finance_quotations finance_quotations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quotations
    ADD CONSTRAINT finance_quotations_pkey PRIMARY KEY (id);


--
-- Name: finance_quote_documents finance_quote_documents_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_documents
    ADD CONSTRAINT finance_quote_documents_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: finance_quote_documents finance_quote_documents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_documents
    ADD CONSTRAINT finance_quote_documents_pkey PRIMARY KEY (id);


--
-- Name: finance_quote_events finance_quote_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_events
    ADD CONSTRAINT finance_quote_events_pkey PRIMARY KEY (id);


--
-- Name: finance_quote_revisions finance_quote_revisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_revisions
    ADD CONSTRAINT finance_quote_revisions_pkey PRIMARY KEY (id);


--
-- Name: finance_quote_revisions finance_quote_revisions_quotation_id_version_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_revisions
    ADD CONSTRAINT finance_quote_revisions_quotation_id_version_unique UNIQUE (quotation_id, version);


--
-- Name: finance_quote_sequences finance_quote_sequences_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_sequences
    ADD CONSTRAINT finance_quote_sequences_pkey PRIMARY KEY (agency_id, year);


--
-- Name: finance_quote_template_versions finance_quote_template_versions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_template_versions
    ADD CONSTRAINT finance_quote_template_versions_pkey PRIMARY KEY (id);


--
-- Name: finance_quote_template_versions finance_quote_template_versions_template_id_version_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_template_versions
    ADD CONSTRAINT finance_quote_template_versions_template_id_version_unique UNIQUE (template_id, version);


--
-- Name: finance_quote_templates finance_quote_templates_agency_id_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_templates
    ADD CONSTRAINT finance_quote_templates_agency_id_id_unique UNIQUE (agency_id, id);


--
-- Name: finance_quote_templates finance_quote_templates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_templates
    ADD CONSTRAINT finance_quote_templates_pkey PRIMARY KEY (id);


--
-- Name: tenant_business_audit_events tenant_business_audit_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tenant_business_audit_events
    ADD CONSTRAINT tenant_business_audit_events_pkey PRIMARY KEY (id);


--
-- Name: agency_master_items master_items_scoped_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.agency_master_items
    ADD CONSTRAINT master_items_scoped_id_unique UNIQUE (agency_id, id);


--
-- Name: agency_master_items master_items_scoped_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.agency_master_items
    ADD CONSTRAINT master_items_scoped_name_unique UNIQUE (agency_id, category, normalized_name);


--
-- Name: workforce_attendance workforce_attendance_one_per_day; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workforce_attendance
    ADD CONSTRAINT workforce_attendance_one_per_day UNIQUE (agency_id, membership_id, local_date);


--
-- Name: workforce_attendance workforce_attendance_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workforce_attendance
    ADD CONSTRAINT workforce_attendance_pkey PRIMARY KEY (agency_id, membership_id, id);


--
-- Name: workforce_holidays workforce_holidays_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workforce_holidays
    ADD CONSTRAINT workforce_holidays_pkey PRIMARY KEY (id);


--
-- Name: workforce_leave workforce_leave_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workforce_leave
    ADD CONSTRAINT workforce_leave_pkey PRIMARY KEY (id);


--
-- Name: booking_assignments_agency_id_membership_id_removed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX booking_assignments_agency_id_membership_id_removed_at_index ON public.booking_assignments USING btree (agency_id, membership_id, removed_at);


--
-- Name: booking_deliverables_agency_id_status_due_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX booking_deliverables_agency_id_status_due_date_index ON public.booking_deliverables USING btree (agency_id, status, due_date);


--
-- Name: booking_documents_agency_id_project_id_archived_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX booking_documents_agency_id_project_id_archived_at_index ON public.booking_documents USING btree (agency_id, project_id, archived_at);


--
-- Name: booking_events_agency_id_status_starts_at_ends_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX booking_events_agency_id_status_starts_at_ends_at_index ON public.booking_events USING btree (agency_id, status, starts_at, ends_at);


--
-- Name: booking_projects_agency_id_archived_at_status_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX booking_projects_agency_id_archived_at_status_created_at_index ON public.booking_projects USING btree (agency_id, archived_at, status, created_at);


--
-- Name: crm_activity_history; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_activity_history ON public.crm_lead_activities USING btree (agency_id, lead_id, created_at, id);


--
-- Name: crm_client_activities_agency_id_client_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_client_activities_agency_id_client_id_created_at_index ON public.crm_client_activities USING btree (agency_id, client_id, created_at);


--
-- Name: crm_clients_agency_id_archived_at_city_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_clients_agency_id_archived_at_city_index ON public.crm_clients USING btree (agency_id, archived_at, city);


--
-- Name: crm_clients_agency_id_archived_at_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_clients_agency_id_archived_at_created_at_index ON public.crm_clients USING btree (agency_id, archived_at, created_at);


--
-- Name: crm_clients_agency_id_archived_at_email_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_clients_agency_id_archived_at_email_index ON public.crm_clients USING btree (agency_id, archived_at, email);


--
-- Name: crm_clients_agency_id_archived_at_name_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_clients_agency_id_archived_at_name_index ON public.crm_clients USING btree (agency_id, archived_at, name);


--
-- Name: crm_clients_agency_id_archived_at_phone_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_clients_agency_id_archived_at_phone_index ON public.crm_clients USING btree (agency_id, archived_at, phone);


--
-- Name: crm_lead_follow_ups_agency_id_status_due_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_lead_follow_ups_agency_id_status_due_date_index ON public.crm_lead_follow_ups USING btree (agency_id, status, due_date);


--
-- Name: crm_leads_agency_id_archived_at_assigned_membership_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_assigned_membership_id_index ON public.crm_leads USING btree (agency_id, archived_at, assigned_membership_id);


--
-- Name: crm_leads_agency_id_archived_at_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_created_at_index ON public.crm_leads USING btree (agency_id, archived_at, created_at);


--
-- Name: crm_leads_agency_id_archived_at_email_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_email_index ON public.crm_leads USING btree (agency_id, archived_at, email);


--
-- Name: crm_leads_agency_id_archived_at_event_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_event_date_index ON public.crm_leads USING btree (agency_id, archived_at, event_date);


--
-- Name: crm_leads_agency_id_archived_at_phone_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_phone_index ON public.crm_leads USING btree (agency_id, archived_at, phone);


--
-- Name: crm_leads_agency_id_archived_at_source_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_source_id_index ON public.crm_leads USING btree (agency_id, archived_at, source_id);


--
-- Name: crm_leads_agency_id_archived_at_stage_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_archived_at_stage_index ON public.crm_leads USING btree (agency_id, archived_at, stage);


--
-- Name: crm_leads_agency_id_client_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX crm_leads_agency_id_client_id_index ON public.crm_leads USING btree (agency_id, client_id);


--
-- Name: crm_one_active_follow_up; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX crm_one_active_follow_up ON public.crm_lead_follow_ups USING btree (agency_id, lead_id) WHERE ((status)::text = 'active'::text);


--
-- Name: finance_one_default_quote_template; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX finance_one_default_quote_template ON public.finance_quote_templates USING btree (agency_id, kind) WHERE ((is_default = true) AND (archived_at IS NULL));


--
-- Name: finance_quotations_agency_id_archived_at_client_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quotations_agency_id_archived_at_client_id_index ON public.finance_quotations USING btree (agency_id, archived_at, client_id);


--
-- Name: finance_quotations_agency_id_archived_at_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quotations_agency_id_archived_at_created_at_index ON public.finance_quotations USING btree (agency_id, archived_at, created_at);


--
-- Name: finance_quotations_agency_id_archived_at_event_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quotations_agency_id_archived_at_event_date_index ON public.finance_quotations USING btree (agency_id, archived_at, event_date);


--
-- Name: finance_quotations_agency_id_archived_at_lead_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quotations_agency_id_archived_at_lead_id_index ON public.finance_quotations USING btree (agency_id, archived_at, lead_id);


--
-- Name: finance_quotations_agency_id_archived_at_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quotations_agency_id_archived_at_status_index ON public.finance_quotations USING btree (agency_id, archived_at, status);


--
-- Name: finance_quotations_agency_id_archived_at_valid_until_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quotations_agency_id_archived_at_valid_until_index ON public.finance_quotations USING btree (agency_id, archived_at, valid_until);


--
-- Name: finance_quote_events_agency_id_target_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quote_events_agency_id_target_id_created_at_index ON public.finance_quote_events USING btree (agency_id, target_id, created_at);


--
-- Name: finance_quote_templates_agency_id_archived_at_kind_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_quote_templates_agency_id_archived_at_kind_index ON public.finance_quote_templates USING btree (agency_id, archived_at, kind);


--
-- Name: identity_audit_agency_created_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX identity_audit_agency_created_index ON public.tenant_business_audit_events USING btree (agency_id, created_at);


--
-- Name: master_items_listing_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX master_items_listing_index ON public.agency_master_items USING btree (agency_id, category, archived_at, sort_order, id);


--
-- Name: workforce_attendance_agency_id_local_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX workforce_attendance_agency_id_local_date_index ON public.workforce_attendance USING btree (agency_id, local_date);


--
-- Name: workforce_leave_agency_id_membership_id_from_date_to_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX workforce_leave_agency_id_membership_id_from_date_to_date_index ON public.workforce_leave USING btree (agency_id, membership_id, from_date, to_date);


--
-- Name: workforce_one_active_holiday; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX workforce_one_active_holiday ON public.workforce_holidays USING btree (agency_id, date) WHERE (archived_at IS NULL);


--
-- Name: workforce_one_open_session; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX workforce_one_open_session ON public.workforce_attendance USING btree (agency_id, membership_id) WHERE (checked_out_at IS NULL);


--
-- Name: agency_master_items agency_master_items_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: agency_settings agency_settings_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: agency_watermark_settings agency_watermark_settings_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_assignments booking_assignments_agency_id_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_assignments
    ADD CONSTRAINT booking_assignments_agency_id_event_id_foreign FOREIGN KEY (agency_id, event_id) REFERENCES public.booking_events(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_assignments booking_assignments_agency_id_membership_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_assignments booking_assignments_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_deliverables booking_deliverables_agency_id_project_id_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_deliverables
    ADD CONSTRAINT booking_deliverables_agency_id_project_id_event_id_foreign FOREIGN KEY (agency_id, project_id, event_id) REFERENCES public.booking_events(agency_id, project_id, id) ON DELETE RESTRICT;


--
-- Name: booking_deliverables booking_deliverables_agency_id_project_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_deliverables
    ADD CONSTRAINT booking_deliverables_agency_id_project_id_foreign FOREIGN KEY (agency_id, project_id) REFERENCES public.booking_projects(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_deliverables booking_deliverables_agency_id_responsible_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_documents booking_documents_agency_id_project_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_documents
    ADD CONSTRAINT booking_documents_agency_id_project_id_foreign FOREIGN KEY (agency_id, project_id) REFERENCES public.booking_projects(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_documents booking_documents_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_events booking_events_agency_id_project_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_events
    ADD CONSTRAINT booking_events_agency_id_project_id_foreign FOREIGN KEY (agency_id, project_id) REFERENCES public.booking_projects(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_notes booking_notes_agency_id_project_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_notes
    ADD CONSTRAINT booking_notes_agency_id_project_id_foreign FOREIGN KEY (agency_id, project_id) REFERENCES public.booking_projects(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_notes booking_notes_author_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_projects booking_projects_agency_id_client_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_agency_id_client_id_foreign FOREIGN KEY (agency_id, client_id) REFERENCES public.crm_clients(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_projects booking_projects_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_projects booking_projects_agency_id_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_agency_id_lead_id_foreign FOREIGN KEY (agency_id, lead_id) REFERENCES public.crm_leads(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_projects booking_projects_agency_id_quotation_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_projects
    ADD CONSTRAINT booking_projects_agency_id_quotation_id_foreign FOREIGN KEY (agency_id, quotation_id) REFERENCES public.finance_quotations(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_projects booking_projects_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: booking_requirements booking_requirements_agency_id_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.booking_requirements
    ADD CONSTRAINT booking_requirements_agency_id_event_id_foreign FOREIGN KEY (agency_id, event_id) REFERENCES public.booking_events(agency_id, id) ON DELETE RESTRICT;


--
-- Name: booking_sequences booking_sequences_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_client_activities crm_client_activities_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_client_activities crm_client_activities_agency_id_client_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_client_activities
    ADD CONSTRAINT crm_client_activities_agency_id_client_id_foreign FOREIGN KEY (agency_id, client_id) REFERENCES public.crm_clients(agency_id, id) ON DELETE RESTRICT;


--
-- Name: crm_clients crm_clients_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_clients crm_clients_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_clients crm_clients_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_lead_activities crm_lead_activities_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_lead_activities crm_lead_activities_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_lead_activities crm_lead_activities_agency_id_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_lead_activities
    ADD CONSTRAINT crm_lead_activities_agency_id_lead_id_foreign FOREIGN KEY (agency_id, lead_id) REFERENCES public.crm_leads(agency_id, id) ON DELETE RESTRICT;


--
-- Name: crm_lead_follow_ups crm_lead_follow_ups_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_lead_follow_ups crm_lead_follow_ups_agency_id_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_lead_follow_ups
    ADD CONSTRAINT crm_lead_follow_ups_agency_id_lead_id_foreign FOREIGN KEY (agency_id, lead_id) REFERENCES public.crm_leads(agency_id, id) ON DELETE RESTRICT;


--
-- Name: crm_leads crm_leads_agency_id_assigned_membership_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_leads crm_leads_agency_id_client_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_leads
    ADD CONSTRAINT crm_leads_agency_id_client_id_foreign FOREIGN KEY (agency_id, client_id) REFERENCES public.crm_clients(agency_id, id) ON DELETE RESTRICT;


--
-- Name: crm_leads crm_leads_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_leads crm_leads_agency_id_source_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.crm_leads
    ADD CONSTRAINT crm_leads_agency_id_source_id_foreign FOREIGN KEY (agency_id, source_id) REFERENCES public.agency_master_items(agency_id, id) ON DELETE RESTRICT;


--
-- Name: crm_leads crm_leads_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: crm_leads crm_leads_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quotations finance_quotations_agency_id_client_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quotations
    ADD CONSTRAINT finance_quotations_agency_id_client_id_foreign FOREIGN KEY (agency_id, client_id) REFERENCES public.crm_clients(agency_id, id) ON DELETE RESTRICT;


--
-- Name: finance_quotations finance_quotations_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quotations finance_quotations_agency_id_lead_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quotations
    ADD CONSTRAINT finance_quotations_agency_id_lead_id_foreign FOREIGN KEY (agency_id, lead_id) REFERENCES public.crm_leads(agency_id, id) ON DELETE RESTRICT;


--
-- Name: finance_quotations finance_quotations_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quotations finance_quotations_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_documents finance_quote_documents_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_documents finance_quote_documents_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_events finance_quote_events_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_events finance_quote_events_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_revisions finance_quote_revisions_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_revisions finance_quote_revisions_agency_id_document_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_revisions
    ADD CONSTRAINT finance_quote_revisions_agency_id_document_id_foreign FOREIGN KEY (agency_id, document_id) REFERENCES public.finance_quote_documents(agency_id, id) ON DELETE RESTRICT;


--
-- Name: finance_quote_revisions finance_quote_revisions_agency_id_quotation_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_revisions
    ADD CONSTRAINT finance_quote_revisions_agency_id_quotation_id_foreign FOREIGN KEY (agency_id, quotation_id) REFERENCES public.finance_quotations(agency_id, id) ON DELETE RESTRICT;


--
-- Name: finance_quote_sequences finance_quote_sequences_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_template_versions finance_quote_template_versions_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: finance_quote_template_versions finance_quote_template_versions_agency_id_template_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_quote_template_versions
    ADD CONSTRAINT finance_quote_template_versions_agency_id_template_id_foreign FOREIGN KEY (agency_id, template_id) REFERENCES public.finance_quote_templates(agency_id, id) ON DELETE RESTRICT;


--
-- Name: finance_quote_templates finance_quote_templates_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: tenant_business_audit_events tenant_business_audit_events_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: tenant_business_audit_events tenant_business_audit_events_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: workforce_attendance workforce_attendance_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: workforce_attendance workforce_attendance_member_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: workforce_holidays workforce_holidays_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: workforce_leave workforce_leave_agency_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: workforce_leave workforce_leave_member_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--




--
-- Name: workforce_leave workforce_leave_type_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workforce_leave
    ADD CONSTRAINT workforce_leave_type_fk FOREIGN KEY (agency_id, leave_type_id) REFERENCES public.agency_master_items(agency_id, id) ON DELETE RESTRICT;


--
-- PostgreSQL database dump complete
--



SQL."\n";
