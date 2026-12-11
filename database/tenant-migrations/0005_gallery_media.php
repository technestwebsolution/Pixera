<?php

/** Dedicated-tenant media schema, reviewed against the existing PostgreSQL source. Central identity references are reconciled by the importer. */
return <<<'SQL'
CREATE TABLE public.agency_face_quotas (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    provider character varying(64) NOT NULL,
    billing_period character varying(16) NOT NULL,
    monthly_index_limit bigint DEFAULT '0'::bigint NOT NULL,
    monthly_index_used bigint DEFAULT '0'::bigint NOT NULL,
    monthly_search_limit bigint DEFAULT '0'::bigint NOT NULL,
    monthly_search_used bigint DEFAULT '0'::bigint NOT NULL,
    monthly_credit_limit bigint DEFAULT '0'::bigint NOT NULL,
    monthly_credit_used bigint DEFAULT '0'::bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT agency_face_quotas_nonneg_chk CHECK (((monthly_index_used >= 0) AND (monthly_search_used >= 0) AND (monthly_credit_used >= 0)))
);

CREATE TABLE public.agency_storage_connections (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    provider character varying(64) NOT NULL,
    external_account_id character varying(191) NOT NULL,
    external_account_email character varying(191),
    encrypted_access_credential text,
    encrypted_refresh_credential text,
    credential_expires_at timestamp(0) without time zone,
    granted_scopes json,
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    connected_by_user_id bigint,
    last_verified_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    lifecycle_generation integer DEFAULT 1 NOT NULL,
    refresh_token_issued_at timestamp(0) without time zone,
    revoked_at timestamp(0) without time zone,
    last_error_code character varying(64),
    CONSTRAINT agency_storage_connections_lifecycle_gen_chk CHECK ((lifecycle_generation >= 1)),
    CONSTRAINT agency_storage_connections_status_chk CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'active'::character varying, 'paused'::character varying, 'revoked'::character varying, 'disconnected'::character varying])::text[])))
);

CREATE TABLE public.asset_variants (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_object_id uuid NOT NULL,
    asset_version integer NOT NULL,
    variant character varying(32) NOT NULL,
    disk character varying(32) DEFAULT 'local'::character varying NOT NULL,
    storage_path character varying(512) NOT NULL,
    mime_type character varying(127) NOT NULL,
    width integer NOT NULL,
    height integer NOT NULL,
    byte_size bigint NOT NULL,
    last_accessed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    status character varying(32) DEFAULT 'ready'::character varying NOT NULL,
    access_count bigint DEFAULT '0'::bigint NOT NULL,
    source_checksum character varying(128),
    generated_at timestamp(0) without time zone,
    CONSTRAINT asset_variants_status_chk CHECK ((((status)::text = ANY ((ARRAY['generating'::character varying, 'ready'::character varying, 'invalidated'::character varying, 'evicted'::character varying, 'failed'::character varying])::text[])) AND (access_count >= 0) AND (byte_size >= 0))),
    CONSTRAINT asset_variants_variant_chk CHECK ((((variant)::text = ANY ((ARRAY['thumb_sm'::character varying, 'thumb_md'::character varying, 'preview'::character varying, 'watermarked_preview'::character varying])::text[])) AND (asset_version >= 1) AND (width > 0) AND (height > 0) AND (byte_size > 0)))
);

CREATE TABLE public.biometric_consents (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    subject_id uuid NOT NULL,
    grant_id uuid NOT NULL,
    lifecycle_generation integer NOT NULL,
    consent_version character varying(64) NOT NULL,
    status character varying(32) DEFAULT 'granted'::character varying NOT NULL,
    ip_hash character varying(64),
    user_agent_digest character varying(64),
    granted_at timestamp(0) without time zone NOT NULL,
    withdrawn_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT biometric_consents_status_chk CHECK ((((status)::text = ANY ((ARRAY['granted'::character varying, 'withdrawn'::character varying, 'expired'::character varying, 'erased'::character varying])::text[])) AND (lifecycle_generation >= 1)))
);

CREATE TABLE public.biometric_deletions (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    subject_id uuid,
    grant_id uuid,
    collection_id uuid,
    scope character varying(32) NOT NULL,
    deletion_mode character varying(32) DEFAULT 'immediate'::character varying NOT NULL,
    phase character varying(32) DEFAULT 'deletion_pending'::character varying NOT NULL,
    fenced_lifecycle_generation integer NOT NULL,
    fenced_index_generation integer,
    external_workflow_id character varying(191),
    attempts integer DEFAULT 0 NOT NULL,
    verified_zero boolean DEFAULT false NOT NULL,
    failure_code character varying(64),
    requested_at timestamp(0) without time zone NOT NULL,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT biometric_deletions_phase_chk CHECK ((((scope)::text = ANY ((ARRAY['subject_erasure'::character varying, 'collection_erasure'::character varying, 'asset_erasure'::character varying, 'consent_withdrawal'::character varying])::text[])) AND ((deletion_mode)::text = ANY ((ARRAY['soft'::character varying, 'immediate'::character varying, 'compliance'::character varying])::text[])) AND ((phase)::text = ANY ((ARRAY['not_deleting'::character varying, 'deletion_pending'::character varying, 'deleting'::character varying, 'completed'::character varying, 'blocked'::character varying])::text[])) AND (fenced_lifecycle_generation >= 1) AND (attempts >= 0)))
);

CREATE TABLE public.face_asset_index_states (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    collection_id uuid NOT NULL,
    gallery_asset_id uuid NOT NULL,
    asset_version integer NOT NULL,
    provider character varying(64) NOT NULL,
    provider_account_namespace character varying(128) NOT NULL,
    index_generation integer NOT NULL,
    provider_photo_id character varying(191) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    faces_detected_count integer DEFAULT 0 NOT NULL,
    last_error_code character varying(64),
    indexed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    operation_id character varying(64),
    idempotency_key character varying(128),
    indexed_face_count integer DEFAULT 0 NOT NULL,
    rejected_face_count integer DEFAULT 0 NOT NULL,
    model_version character varying(64),
    attempts integer DEFAULT 0 NOT NULL,
    claimed_by character varying(128),
    claim_token character varying(64),
    claim_generation integer DEFAULT 0 NOT NULL,
    lease_expires_at timestamp(0) without time zone,
    last_attempted_at timestamp(0) without time zone,
    reconciled_at timestamp(0) without time zone,
    CONSTRAINT face_asset_index_states_status_chk CHECK ((((status)::text = ANY ((ARRAY['pending'::character varying, 'processing'::character varying, 'indexed'::character varying, 'no_faces'::character varying, 'rejected_quality'::character varying, 'failed'::character varying, 'reconciliation_required'::character varying, 'stale'::character varying, 'deleted'::character varying, 'excluded'::character varying])::text[])) AND (asset_version >= 1) AND (index_generation >= 1) AND (faces_detected_count >= 0) AND (indexed_face_count >= 0) AND (rejected_face_count >= 0) AND (attempts >= 0) AND (claim_generation >= 0)))
);

CREATE TABLE public.face_collections (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    provider character varying(64) NOT NULL,
    provider_account_namespace character varying(128) NOT NULL,
    external_collection_id character varying(191) NOT NULL,
    index_generation integer DEFAULT 1 NOT NULL,
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    deletion_phase character varying(32) DEFAULT 'not_deleting'::character varying NOT NULL,
    deletion_mode character varying(32),
    indexed_photo_count integer DEFAULT 0 NOT NULL,
    last_verified_zero_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    provider_verified_at timestamp(0) without time zone,
    CONSTRAINT face_collections_deletion_chk CHECK (((deletion_phase)::text = ANY ((ARRAY['not_deleting'::character varying, 'deletion_pending'::character varying, 'deleting'::character varying, 'completed'::character varying, 'blocked'::character varying])::text[]))),
    CONSTRAINT face_collections_status_chk CHECK ((((status)::text = ANY ((ARRAY['creating'::character varying, 'active'::character varying, 'deleting'::character varying, 'deleted'::character varying, 'failed'::character varying])::text[])) AND (index_generation >= 1) AND (indexed_photo_count >= 0)))
);

CREATE TABLE public.face_provider_references (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    index_state_id uuid NOT NULL,
    face_index integer NOT NULL,
    provider_face_id character varying(191) NOT NULL,
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT face_provider_references_status_chk CHECK ((((status)::text = ANY ((ARRAY['active'::character varying, 'deleted'::character varying])::text[])) AND (face_index >= 0)))
);

CREATE TABLE public.face_provider_usage_logs (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid,
    provider character varying(64) NOT NULL,
    provider_account_namespace character varying(128) NOT NULL,
    operation_type character varying(48) NOT NULL,
    idempotency_key character varying(128) NOT NULL,
    credits_used integer DEFAULT 0 NOT NULL,
    estimated_micro_usd bigint DEFAULT '0'::bigint NOT NULL,
    http_status_band character varying(16) DEFAULT '2xx'::character varying NOT NULL,
    attempts integer DEFAULT 1 NOT NULL,
    recorded_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    usage_state character varying(32) DEFAULT 'confirmed'::character varying NOT NULL,
    pricing_version character varying(48),
    provider_credits_remaining bigint,
    operation_phase character varying(48),
    billing_period character varying(7),
    credits_reserved integer DEFAULT 0 NOT NULL,
    CONSTRAINT face_provider_usage_logs_nonneg_chk CHECK (((credits_used >= 0) AND (estimated_micro_usd >= 0) AND (attempts >= 1) AND ((operation_type)::text = ANY ((ARRAY['index_photo'::character varying, 'search_selfie'::character varying, 'create_collection'::character varying, 'delete_collection'::character varying, 'delete_photo'::character varying])::text[])))),
    CONSTRAINT face_provider_usage_logs_phase_chk CHECK (((operation_phase IS NULL) OR ((operation_phase)::text = ANY ((ARRAY['reserved_not_transmitted'::character varying, 'provider_dispatched'::character varying, 'provider_outcome_unknown'::character varying, 'provider_success_confirmed'::character varying, 'provider_success_persistence_failed'::character varying, 'completed'::character varying, 'confirmed_uncharged_failure'::character varying])::text[])))),
    CONSTRAINT face_provider_usage_logs_reserved_chk CHECK ((credits_reserved >= 0)),
    CONSTRAINT face_provider_usage_logs_state_chk CHECK (((usage_state)::text = ANY ((ARRAY['reserved'::character varying, 'confirmed'::character varying, 'ambiguous'::character varying, 'released'::character varying])::text[])))
);

CREATE TABLE public.face_sandbox_run_budgets (
    id uuid NOT NULL,
    run_id character varying(128) NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    external_collection_id character varying(128) NOT NULL,
    indexing_calls integer DEFAULT 0 NOT NULL,
    search_calls integer DEFAULT 0 NOT NULL,
    credits_reserved integer DEFAULT 0 NOT NULL,
    max_indexing_calls integer DEFAULT 10 NOT NULL,
    max_search_calls integer DEFAULT 5 NOT NULL,
    max_credits integer DEFAULT 1395 NOT NULL,
    last_reserved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT face_sandbox_run_budgets_credits_chk CHECK (((credits_reserved >= 0) AND (max_credits >= 0) AND (max_credits <= 1395) AND (credits_reserved <= max_credits))),
    CONSTRAINT face_sandbox_run_budgets_idx_chk CHECK (((indexing_calls >= 0) AND (max_indexing_calls >= 0) AND (max_indexing_calls <= 10) AND (indexing_calls <= max_indexing_calls))),
    CONSTRAINT face_sandbox_run_budgets_srch_chk CHECK (((search_calls >= 0) AND (max_search_calls >= 0) AND (max_search_calls <= 5) AND (search_calls <= max_search_calls)))
);

CREATE TABLE public.face_search_matches (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    search_session_id uuid NOT NULL,
    gallery_asset_id uuid NOT NULL,
    matched_asset_version integer NOT NULL,
    similarity_score numeric(7,4) NOT NULL,
    rank_order integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT face_search_matches_bounds_chk CHECK (((matched_asset_version >= 1) AND (similarity_score >= (0)::numeric) AND (similarity_score <= (100)::numeric) AND (rank_order >= 1)))
);

CREATE TABLE public.face_search_sessions (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    subject_id uuid NOT NULL,
    grant_id uuid NOT NULL,
    consent_id uuid NOT NULL,
    collection_id uuid NOT NULL,
    temporary_selfie_id uuid,
    provider character varying(64) NOT NULL,
    provider_account_namespace character varying(128) NOT NULL,
    index_generation integer NOT NULL,
    lifecycle_generation integer NOT NULL,
    idempotency_key character varying(128) NOT NULL,
    status character varying(32) DEFAULT 'queued'::character varying NOT NULL,
    reason character varying(48),
    match_count integer DEFAULT 0 NOT NULL,
    expires_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    model_version character varying(64),
    threshold_config_version character varying(48),
    threshold_used numeric(5,4),
    usage_status character varying(32),
    provider_truncated boolean DEFAULT false NOT NULL,
    timing_metrics json,
    cancelled_at timestamp(0) without time zone,
    selfie_digest character varying(64),
    execution_phase character varying(48),
    execution_claim_token character varying(64),
    execution_claim_generation integer DEFAULT 0 NOT NULL,
    execution_claimed_by character varying(128),
    execution_lease_expires_at timestamp(0) without time zone,
    CONSTRAINT face_search_sessions_claim_gen_chk CHECK ((execution_claim_generation >= 0)),
    CONSTRAINT face_search_sessions_exec_phase_chk CHECK (((execution_phase IS NULL) OR ((execution_phase)::text = ANY ((ARRAY['idle'::character varying, 'claiming'::character varying, 'reserved_not_transmitted'::character varying, 'provider_dispatched'::character varying, 'provider_outcome_unknown'::character varying, 'provider_success_confirmed'::character varying, 'provider_success_persistence_failed'::character varying, 'completed'::character varying, 'cancelled'::character varying, 'confirmed_uncharged_failure'::character varying])::text[])))),
    CONSTRAINT face_search_sessions_status_chk CHECK ((((status)::text = ANY ((ARRAY['queued'::character varying, 'running'::character varying, 'succeeded'::character varying, 'no_face'::character varying, 'low_quality_selfie'::character varying, 'multi_face'::character varying, 'no_match'::character varying, 'low_confidence'::character varying, 'failed'::character varying, 'cancelled'::character varying, 'expired'::character varying])::text[])) AND (index_generation >= 1) AND (lifecycle_generation >= 1) AND (match_count >= 0))),
    CONSTRAINT face_search_sessions_threshold_chk CHECK (((threshold_used IS NULL) OR ((threshold_used >= (0)::numeric) AND (threshold_used <= (1)::numeric)))),
    CONSTRAINT face_search_sessions_usage_chk CHECK (((usage_status IS NULL) OR ((usage_status)::text = ANY ((ARRAY['reserved'::character varying, 'confirmed'::character varying, 'ambiguous'::character varying, 'released'::character varying, 'not_charged'::character varying])::text[]))))
);

CREATE TABLE public.galleries (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    event_id uuid,
    storage_connection_id uuid,
    linked_folder_id uuid,
    title character varying(200) NOT NULL,
    slug character varying(160) NOT NULL,
    status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    access_policy character varying(32) DEFAULT 'link_only'::character varying NOT NULL,
    full_gallery_enabled boolean DEFAULT true NOT NULL,
    face_recognition_enabled boolean DEFAULT false NOT NULL,
    download_allowed_default boolean DEFAULT true NOT NULL,
    watermark_required_default boolean DEFAULT false NOT NULL,
    lifecycle_generation integer DEFAULT 1 NOT NULL,
    published_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    biometric_indexing_authorized boolean DEFAULT false NOT NULL,
    face_indexing_paused boolean DEFAULT false NOT NULL,
    face_indexing_paused_reason character varying(64),
    face_indexing_paused_at timestamp(0) without time zone,
    face_index_limit integer,
    expires_at timestamp(0) without time zone,
    event_date date,
    CONSTRAINT galleries_access_policy_chk CHECK (((access_policy)::text = ANY ((ARRAY['link_only'::character varying, 'restricted'::character varying, 'disabled'::character varying])::text[]))),
    CONSTRAINT galleries_face_index_limit_chk CHECK (((face_index_limit IS NULL) OR (face_index_limit >= 0))),
    CONSTRAINT galleries_lifecycle_gen_chk CHECK ((lifecycle_generation >= 1)),
    CONSTRAINT galleries_status_chk CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying, 'archived'::character varying, 'deleted'::character varying])::text[])))
);

CREATE TABLE public.gallery_assets (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    storage_object_id uuid NOT NULL,
    current_version integer DEFAULT 1 NOT NULL,
    source_kind character varying(32) NOT NULL,
    publication_status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    captured_at timestamp(0) without time zone,
    published_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    biometric_excluded boolean DEFAULT false NOT NULL,
    biometric_excluded_at timestamp(0) without time zone,
    last_intentional_publication_status character varying(32),
    last_synced_at timestamp(0) without time zone,
    CONSTRAINT gallery_assets_intentional_pub_chk CHECK (((last_intentional_publication_status IS NULL) OR ((last_intentional_publication_status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying, 'hidden'::character varying])::text[])))),
    CONSTRAINT gallery_assets_status_chk CHECK (((publication_status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying, 'hidden'::character varying, 'unavailable'::character varying, 'deleted'::character varying])::text[]))),
    CONSTRAINT gallery_assets_version_chk CHECK ((current_version >= 1))
);

CREATE TABLE public.gallery_grants (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    subject_id uuid NOT NULL,
    authorization_kind character varying(32) DEFAULT 'guest'::character varying NOT NULL,
    allowed_mode character varying(32) DEFAULT 'both'::character varying NOT NULL,
    token_hash character varying(64) NOT NULL,
    download_allowed boolean DEFAULT true NOT NULL,
    watermark_required boolean DEFAULT false NOT NULL,
    lifecycle_generation integer DEFAULT 1 NOT NULL,
    expires_at timestamp(0) without time zone,
    revoked_at timestamp(0) without time zone,
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    share_reference character varying(64),
    CONSTRAINT gallery_grants_modes_chk CHECK ((((authorization_kind)::text = ANY ((ARRAY['guest'::character varying, 'account'::character varying])::text[])) AND ((allowed_mode)::text = ANY ((ARRAY['full'::character varying, 'personalized'::character varying, 'both'::character varying])::text[])) AND (lifecycle_generation >= 1)))
);

CREATE TABLE public.gallery_subjects (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    subject_type character varying(32) NOT NULL,
    user_id bigint,
    display_label character varying(120),
    lifecycle_generation integer DEFAULT 1 NOT NULL,
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT gallery_subjects_status_chk CHECK ((((status)::text = ANY ((ARRAY['active'::character varying, 'revoked'::character varying, 'erased'::character varying])::text[])) AND (lifecycle_generation >= 1))),
    CONSTRAINT gallery_subjects_type_user_chk CHECK (((((subject_type)::text = 'guest'::text) AND (user_id IS NULL)) OR (((subject_type)::text = 'registered_account'::text) AND (user_id IS NOT NULL))))
);

CREATE TABLE public.media_upload_intents (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    idempotency_key character varying(128) NOT NULL,
    original_filename character varying(255) NOT NULL,
    mime_type character varying(127) NOT NULL,
    expected_byte_size bigint NOT NULL,
    expected_checksum character varying(128) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    storage_object_id uuid,
    gallery_asset_id uuid,
    initiated_by_user_id bigint,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    storage_connection_id uuid,
    target_folder_id character varying(191),
    encrypted_upload_session_uri text,
    uploaded_bytes bigint DEFAULT '0'::bigint NOT NULL,
    external_file_id character varying(191),
    temp_disk character varying(32),
    temp_storage_path character varying(512),
    cleanup_status character varying(32) DEFAULT 'not_needed'::character varying NOT NULL,
    cleanup_attempts integer DEFAULT 0 NOT NULL,
    last_error_code character varying(64),
    connection_generation integer,
    CONSTRAINT media_upload_intents_cleanup_status_chk CHECK ((((cleanup_status)::text = ANY ((ARRAY['not_needed'::character varying, 'deletion_requested'::character varying, 'cleanup_pending'::character varying, 'cleanup_failed'::character varying, 'cleanup_verified'::character varying])::text[])) AND (uploaded_bytes >= 0) AND (cleanup_attempts >= 0))),
    CONSTRAINT media_upload_intents_size_chk CHECK ((expected_byte_size > 0)),
    CONSTRAINT media_upload_intents_status_chk CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'uploading'::character varying, 'uploaded'::character varying, 'registered'::character varying, 'failed'::character varying, 'expired'::character varying, 'abandoned'::character varying])::text[])))
);

CREATE TABLE public.storage_linked_folders (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_connection_id uuid NOT NULL,
    external_folder_id character varying(191) NOT NULL,
    folder_name character varying(255) NOT NULL,
    sync_status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    last_synced_at timestamp(0) without time zone,
    last_error_code character varying(64),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    sync_phase character varying(32) DEFAULT 'idle'::character varying NOT NULL,
    inventory_next_page_token text,
    inventory_completed_at timestamp(0) without time zone,
    sync_started_at timestamp(0) without time zone,
    discovered_count integer DEFAULT 0 NOT NULL,
    registered_count integer DEFAULT 0 NOT NULL,
    updated_count integer DEFAULT 0 NOT NULL,
    unavailable_count integer DEFAULT 0 NOT NULL,
    failed_count integer DEFAULT 0 NOT NULL,
    last_error_message character varying(255),
    recovery_started_at timestamp(0) without time zone,
    CONSTRAINT storage_linked_folders_phase_chk CHECK ((((sync_phase)::text = ANY ((ARRAY['idle'::character varying, 'inventory_pending'::character varying, 'inventory_running'::character varying, 'syncing'::character varying, 'completed'::character varying, 'reauth_required'::character varying, 'failed'::character varying])::text[])) AND (discovered_count >= 0) AND (registered_count >= 0) AND (updated_count >= 0) AND (unavailable_count >= 0) AND (failed_count >= 0))),
    CONSTRAINT storage_linked_folders_sync_status_chk CHECK (((sync_status)::text = ANY ((ARRAY['active'::character varying, 'paused'::character varying, 'detached'::character varying, 'error'::character varying])::text[])))
);

CREATE TABLE public.storage_notification_channels (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_connection_id uuid NOT NULL,
    linked_folder_id uuid,
    external_channel_id character varying(191) NOT NULL,
    external_resource_id character varying(191),
    channel_secret_hash character varying(64) NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    connection_generation integer DEFAULT 1 NOT NULL,
    registration_status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    renewal_status character varying(32) DEFAULT 'idle'::character varying NOT NULL,
    last_notification_at timestamp(0) without time zone,
    last_message_number bigint,
    last_resource_state character varying(32),
    renewed_from_channel_id uuid,
    stopped_at timestamp(0) without time zone,
    last_error_code character varying(64),
    CONSTRAINT storage_notification_channels_lifecycle_chk CHECK (((connection_generation >= 1) AND ((registration_status)::text = ANY ((ARRAY['pending'::character varying, 'active'::character varying, 'renewing'::character varying, 'stopped'::character varying, 'expired'::character varying, 'failed'::character varying])::text[])) AND ((renewal_status)::text = ANY ((ARRAY['idle'::character varying, 'scheduled'::character varying, 'renewing'::character varying, 'renewed'::character varying, 'failed'::character varying])::text[])))),
    CONSTRAINT storage_notification_channels_status_chk CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'expiring'::character varying, 'expired'::character varying, 'stopped'::character varying, 'failed'::character varying])::text[])))
);

CREATE TABLE public.storage_oauth_states (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    user_id bigint NOT NULL,
    provider character varying(64) DEFAULT 'google_drive'::character varying NOT NULL,
    state_hash character varying(64) NOT NULL,
    encrypted_code_verifier text NOT NULL,
    redirect_uri character varying(512) NOT NULL,
    return_to character varying(255),
    expires_at timestamp(0) without time zone NOT NULL,
    consumed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    session_id_hash character varying(64)
);

CREATE TABLE public.storage_object_versions (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_object_id uuid NOT NULL,
    version_number integer NOT NULL,
    content_checksum character varying(128) NOT NULL,
    mime_type character varying(127) NOT NULL,
    byte_size bigint NOT NULL,
    width integer,
    height integer,
    external_revision_id character varying(191),
    private_storage_path character varying(512),
    created_at timestamp(0) without time zone,
    CONSTRAINT storage_object_versions_positive_chk CHECK (((version_number >= 1) AND (byte_size > 0)))
);

CREATE TABLE public.storage_objects (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_connection_id uuid,
    source_kind character varying(32) NOT NULL,
    external_file_id character varying(191),
    current_version integer DEFAULT 1 NOT NULL,
    original_filename character varying(255) NOT NULL,
    mime_type character varying(127) NOT NULL,
    byte_size bigint NOT NULL,
    width integer,
    height integer,
    content_checksum character varying(128) NOT NULL,
    private_storage_path character varying(512),
    status character varying(32) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    external_parent_folder_id character varying(191),
    CONSTRAINT storage_objects_source_kind_chk CHECK (((source_kind)::text = ANY ((ARRAY['google_drive'::character varying, 'direct_upload'::character varying, 'fake'::character varying])::text[]))),
    CONSTRAINT storage_objects_status_chk CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'inactive'::character varying, 'deleted'::character varying])::text[]))),
    CONSTRAINT storage_objects_version_chk CHECK (((current_version >= 1) AND (byte_size > 0)))
);

CREATE TABLE public.storage_sync_cursors (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_connection_id uuid NOT NULL,
    linked_folder_id uuid,
    cursor_scope character varying(32) DEFAULT 'drive_changes'::character varying NOT NULL,
    cursor_value text,
    cursor_updated_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    connection_generation integer DEFAULT 1 NOT NULL,
    pending_next_page_token text,
    last_reconciled_at timestamp(0) without time zone,
    CONSTRAINT storage_sync_cursors_gen_chk CHECK ((connection_generation >= 1)),
    CONSTRAINT storage_sync_cursors_scope_chk CHECK (((cursor_scope)::text = ANY ((ARRAY['drive_changes'::character varying, 'folder_listing'::character varying])::text[])))
);

CREATE TABLE public.storage_sync_work_intents (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    storage_connection_id uuid NOT NULL,
    linked_folder_id uuid,
    intent_type character varying(48) NOT NULL,
    dedupe_key character varying(128) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    attempts integer DEFAULT 0 NOT NULL,
    available_at timestamp(0) without time zone,
    claimed_at timestamp(0) without time zone,
    claimed_by character varying(128),
    completed_at timestamp(0) without time zone,
    last_error_code character varying(64),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    target_id uuid,
    asset_version integer,
    variant character varying(32),
    connection_generation integer,
    gallery_lifecycle_generation integer,
    payload json,
    lease_expires_at timestamp(0) without time zone,
    claim_token character varying(64),
    claim_generation integer DEFAULT 0 NOT NULL,
    recheck_requested_at timestamp(0) without time zone,
    CONSTRAINT storage_sync_work_intents_attempts_chk CHECK ((attempts >= 0)),
    CONSTRAINT storage_sync_work_intents_claim_gen_chk CHECK ((claim_generation >= 0)),
    CONSTRAINT storage_sync_work_intents_status_chk CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'claimed'::character varying, 'completed'::character varying, 'failed'::character varying, 'cancelled'::character varying])::text[]))),
    CONSTRAINT storage_sync_work_intents_type_chk CHECK (((intent_type)::text = ANY ((ARRAY['folder_delta_sync'::character varying, 'full_resync'::character varying, 'channel_renewal'::character varying, 'webhook_dirty_signal'::character varying, 'drive_sync_changes'::character varying, 'drive_initial_inventory'::character varying, 'drive_full_recovery'::character varying, 'generate_thumbnail'::character varying, 'face_index_prepare'::character varying, 'face_index_remove'::character varying])::text[])))
);

CREATE TABLE public.temporary_selfies (
    id uuid NOT NULL,
    agency_id uuid NOT NULL,
    gallery_id uuid NOT NULL,
    subject_id uuid NOT NULL,
    consent_id uuid NOT NULL,
    disk character varying(32) DEFAULT 'local'::character varying NOT NULL,
    storage_path character varying(512) NOT NULL,
    mime_type character varying(127) NOT NULL,
    byte_size bigint NOT NULL,
    width integer NOT NULL,
    height integer NOT NULL,
    content_checksum character varying(128) NOT NULL,
    status character varying(32) DEFAULT 'staged'::character varying NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    purged_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    physical_cleanup_status character varying(32) DEFAULT 'not_requested'::character varying NOT NULL,
    cleanup_attempts integer DEFAULT 0 NOT NULL,
    cleanup_last_error character varying(64),
    cleanup_verified_at timestamp(0) without time zone,
    grant_id uuid NOT NULL,
    CONSTRAINT temporary_selfies_physical_cleanup_chk CHECK ((((physical_cleanup_status)::text = ANY ((ARRAY['not_requested'::character varying, 'deletion_requested'::character varying, 'cleanup_pending'::character varying, 'cleanup_failed'::character varying, 'cleanup_verified'::character varying])::text[])) AND (cleanup_attempts >= 0))),
    CONSTRAINT temporary_selfies_status_chk CHECK ((((status)::text = ANY ((ARRAY['staged'::character varying, 'consumed'::character varying, 'purged'::character varying, 'expired'::character varying])::text[])) AND (byte_size > 0) AND (width > 0) AND (height > 0)))
);

ALTER TABLE ONLY public.agency_face_quotas
    ADD CONSTRAINT agency_face_quotas_period_unique UNIQUE (agency_id, provider, billing_period);

ALTER TABLE ONLY public.agency_face_quotas
    ADD CONSTRAINT agency_face_quotas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.agency_storage_connections
    ADD CONSTRAINT agency_storage_connections_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.agency_storage_connections
    ADD CONSTRAINT agency_storage_connections_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asset_variants
    ADD CONSTRAINT asset_variants_object_version_variant_unique UNIQUE (agency_id, storage_object_id, asset_version, variant);

ALTER TABLE ONLY public.asset_variants
    ADD CONSTRAINT asset_variants_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.biometric_consents
    ADD CONSTRAINT biometric_consents_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.biometric_consents
    ADD CONSTRAINT biometric_consents_grant_gen_unique UNIQUE (agency_id, gallery_id, subject_id, grant_id, lifecycle_generation);

ALTER TABLE ONLY public.biometric_consents
    ADD CONSTRAINT biometric_consents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.biometric_consents
    ADD CONSTRAINT biometric_consents_scoped_grant_id_unique UNIQUE (agency_id, gallery_id, subject_id, grant_id, id);

ALTER TABLE ONLY public.biometric_deletions
    ADD CONSTRAINT biometric_deletions_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.biometric_deletions
    ADD CONSTRAINT biometric_deletions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_collection_asset_ver_unique UNIQUE (agency_id, collection_id, gallery_asset_id, asset_version);

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_operation_unique UNIQUE (agency_id, operation_id);

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_provider_photo_unique UNIQUE (provider, provider_account_namespace, provider_photo_id);

ALTER TABLE ONLY public.face_collections
    ADD CONSTRAINT face_collections_agency_gallery_id_unique UNIQUE (agency_id, gallery_id, id);

ALTER TABLE ONLY public.face_collections
    ADD CONSTRAINT face_collections_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.face_collections
    ADD CONSTRAINT face_collections_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_collections
    ADD CONSTRAINT face_collections_provider_external_unique UNIQUE (provider, provider_account_namespace, external_collection_id);

ALTER TABLE ONLY public.face_collections
    ADD CONSTRAINT face_collections_scoped_id_unique UNIQUE (agency_id, gallery_id, provider, provider_account_namespace, id);

ALTER TABLE ONLY public.face_provider_references
    ADD CONSTRAINT face_provider_references_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_provider_references
    ADD CONSTRAINT face_provider_references_state_face_unique UNIQUE (agency_id, index_state_id, face_index);

ALTER TABLE ONLY public.face_provider_usage_logs
    ADD CONSTRAINT face_provider_usage_logs_idempotency_unique UNIQUE (agency_id, provider, operation_type, idempotency_key);

ALTER TABLE ONLY public.face_provider_usage_logs
    ADD CONSTRAINT face_provider_usage_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_sandbox_run_budgets
    ADD CONSTRAINT face_sandbox_run_budgets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_sandbox_run_budgets
    ADD CONSTRAINT face_sandbox_run_budgets_run_id_unique UNIQUE (run_id);

ALTER TABLE ONLY public.face_search_matches
    ADD CONSTRAINT face_search_matches_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_search_matches
    ADD CONSTRAINT face_search_matches_session_asset_unique UNIQUE (agency_id, search_session_id, gallery_asset_id);

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_agency_gallery_id_unique UNIQUE (agency_id, gallery_id, id);

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_scoped_idempotency_unique UNIQUE (agency_id, gallery_id, subject_id, grant_id, consent_id, collection_id, index_generation, idempotency_key);

ALTER TABLE ONLY public.galleries
    ADD CONSTRAINT galleries_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.galleries
    ADD CONSTRAINT galleries_agency_slug_unique UNIQUE (agency_id, slug);

ALTER TABLE ONLY public.galleries
    ADD CONSTRAINT galleries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.gallery_assets
    ADD CONSTRAINT gallery_assets_agency_gallery_id_unique UNIQUE (agency_id, gallery_id, id);

ALTER TABLE ONLY public.gallery_assets
    ADD CONSTRAINT gallery_assets_gallery_object_unique UNIQUE (agency_id, gallery_id, storage_object_id);

ALTER TABLE ONLY public.gallery_assets
    ADD CONSTRAINT gallery_assets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.gallery_grants
    ADD CONSTRAINT gallery_grants_composite_unique UNIQUE (agency_id, gallery_id, subject_id, id);

ALTER TABLE ONLY public.gallery_grants
    ADD CONSTRAINT gallery_grants_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.gallery_grants
    ADD CONSTRAINT gallery_grants_share_reference_unique UNIQUE (share_reference);

ALTER TABLE ONLY public.gallery_grants
    ADD CONSTRAINT gallery_grants_token_hash_unique UNIQUE (token_hash);

ALTER TABLE ONLY public.gallery_subjects
    ADD CONSTRAINT gallery_subjects_composite_unique UNIQUE (agency_id, gallery_id, id);

ALTER TABLE ONLY public.gallery_subjects
    ADD CONSTRAINT gallery_subjects_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.media_upload_intents
    ADD CONSTRAINT media_upload_intents_idempotency_unique UNIQUE (agency_id, gallery_id, idempotency_key);

ALTER TABLE ONLY public.media_upload_intents
    ADD CONSTRAINT media_upload_intents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_linked_folders
    ADD CONSTRAINT storage_linked_folders_agency_conn_id_unique UNIQUE (agency_id, storage_connection_id, id);

ALTER TABLE ONLY public.storage_linked_folders
    ADD CONSTRAINT storage_linked_folders_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.storage_linked_folders
    ADD CONSTRAINT storage_linked_folders_external_unique UNIQUE (agency_id, storage_connection_id, external_folder_id);

ALTER TABLE ONLY public.storage_linked_folders
    ADD CONSTRAINT storage_linked_folders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_notification_channels
    ADD CONSTRAINT storage_notification_channels_agency_ext_unique UNIQUE (agency_id, external_channel_id);

ALTER TABLE ONLY public.storage_notification_channels
    ADD CONSTRAINT storage_notification_channels_external_unique UNIQUE (external_channel_id);

ALTER TABLE ONLY public.storage_notification_channels
    ADD CONSTRAINT storage_notification_channels_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_oauth_states
    ADD CONSTRAINT storage_oauth_states_hash_unique UNIQUE (state_hash);

ALTER TABLE ONLY public.storage_oauth_states
    ADD CONSTRAINT storage_oauth_states_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_object_versions
    ADD CONSTRAINT storage_object_versions_composite_unique UNIQUE (agency_id, storage_object_id, version_number);

ALTER TABLE ONLY public.storage_object_versions
    ADD CONSTRAINT storage_object_versions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_objects
    ADD CONSTRAINT storage_objects_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.storage_objects
    ADD CONSTRAINT storage_objects_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_sync_cursors
    ADD CONSTRAINT storage_sync_cursors_folder_scope_unique UNIQUE (agency_id, storage_connection_id, cursor_scope, linked_folder_id);

ALTER TABLE ONLY public.storage_sync_cursors
    ADD CONSTRAINT storage_sync_cursors_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.storage_sync_work_intents
    ADD CONSTRAINT storage_sync_work_intents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.temporary_selfies
    ADD CONSTRAINT temporary_selfies_agency_id_unique UNIQUE (agency_id, id);

ALTER TABLE ONLY public.temporary_selfies
    ADD CONSTRAINT temporary_selfies_full_scope_id_unique UNIQUE (agency_id, gallery_id, subject_id, grant_id, consent_id, id);

ALTER TABLE ONLY public.temporary_selfies
    ADD CONSTRAINT temporary_selfies_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.temporary_selfies
    ADD CONSTRAINT temporary_selfies_scoped_id_unique UNIQUE (agency_id, gallery_id, subject_id, id);

CREATE INDEX agency_storage_connections_agency_status_idx ON public.agency_storage_connections USING btree (agency_id, status);

CREATE UNIQUE INDEX agency_storage_connections_one_active_per_agency ON public.agency_storage_connections USING btree (agency_id) WHERE ((status)::text = 'active'::text);

CREATE INDEX asset_variants_agency_lru_idx ON public.asset_variants USING btree (agency_id, status, last_accessed_at);

CREATE INDEX asset_variants_global_lru_idx ON public.asset_variants USING btree (status, last_accessed_at);

CREATE UNIQUE INDEX biometric_consents_one_active_per_grant ON public.biometric_consents USING btree (agency_id, gallery_id, subject_id, grant_id) WHERE ((status)::text = 'granted'::text);

CREATE INDEX biometric_deletions_gallery_phase_idx ON public.biometric_deletions USING btree (agency_id, gallery_id, phase);

CREATE INDEX face_asset_index_states_col_photo_idx ON public.face_asset_index_states USING btree (agency_id, collection_id, index_generation, status, provider_photo_id);

CREATE INDEX face_asset_index_states_excl_lookup_idx ON public.face_asset_index_states USING btree (agency_id, gallery_id, gallery_asset_id, status, asset_version);

CREATE INDEX face_asset_index_states_gallery_status_idx ON public.face_asset_index_states USING btree (agency_id, gallery_id, status);

CREATE UNIQUE INDEX face_collections_one_active_per_gallery_provider ON public.face_collections USING btree (agency_id, gallery_id, provider, provider_account_namespace) WHERE ((status)::text = ANY ((ARRAY['creating'::character varying, 'active'::character varying])::text[]));

CREATE INDEX face_sandbox_run_budgets_scope_idx ON public.face_sandbox_run_budgets USING btree (agency_id, gallery_id);

CREATE INDEX face_search_matches_rank_fetch_idx ON public.face_search_matches USING btree (agency_id, gallery_id, search_session_id, rank_order, id);

CREATE INDEX face_search_matches_session_rank_idx ON public.face_search_matches USING btree (agency_id, search_session_id, rank_order);

CREATE INDEX face_search_sessions_active_subject_idx ON public.face_search_sessions USING btree (agency_id, gallery_id, subject_id, status, completed_at);

CREATE INDEX face_search_sessions_latest_auth_idx ON public.face_search_sessions USING btree (agency_id, gallery_id, subject_id, grant_id, lifecycle_generation, completed_at);

CREATE INDEX galleries_agency_status_idx ON public.galleries USING btree (agency_id, status);

CREATE INDEX gallery_assets_browse_idx ON public.gallery_assets USING btree (agency_id, gallery_id, publication_status, sort_order);

CREATE INDEX storage_notification_channels_expiry_idx ON public.storage_notification_channels USING btree (status, expires_at);

CREATE INDEX storage_oauth_states_lookup_idx ON public.storage_oauth_states USING btree (agency_id, user_id, expires_at);

CREATE UNIQUE INDEX storage_objects_external_file_unique ON public.storage_objects USING btree (agency_id, storage_connection_id, external_file_id) WHERE (external_file_id IS NOT NULL);

CREATE UNIQUE INDEX storage_sync_cursors_connection_scope_unique ON public.storage_sync_cursors USING btree (agency_id, storage_connection_id, cursor_scope) WHERE (linked_folder_id IS NULL);

CREATE UNIQUE INDEX storage_sync_work_intents_active_dedupe_unique ON public.storage_sync_work_intents USING btree (agency_id, storage_connection_id, dedupe_key) WHERE ((status)::text = ANY ((ARRAY['pending'::character varying, 'claimed'::character varying])::text[]));

CREATE INDEX storage_sync_work_intents_agency_status_idx ON public.storage_sync_work_intents USING btree (agency_id, status, intent_type);

CREATE INDEX storage_sync_work_intents_claim_fence_idx ON public.storage_sync_work_intents USING btree (agency_id, id, claim_generation);

CREATE INDEX storage_sync_work_intents_lease_idx ON public.storage_sync_work_intents USING btree (status, lease_expires_at);

CREATE INDEX storage_sync_work_intents_queue_idx ON public.storage_sync_work_intents USING btree (status, available_at);

ALTER TABLE ONLY public.asset_variants
    ADD CONSTRAINT asset_variants_object_version_fk FOREIGN KEY (agency_id, storage_object_id, asset_version) REFERENCES public.storage_object_versions(agency_id, storage_object_id, version_number) ON DELETE RESTRICT;

ALTER TABLE ONLY public.biometric_consents
    ADD CONSTRAINT biometric_consents_grant_fk FOREIGN KEY (agency_id, gallery_id, subject_id, grant_id) REFERENCES public.gallery_grants(agency_id, gallery_id, subject_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.biometric_deletions
    ADD CONSTRAINT biometric_deletions_collection_gallery_fk FOREIGN KEY (agency_id, gallery_id, collection_id) REFERENCES public.face_collections(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.biometric_deletions
    ADD CONSTRAINT biometric_deletions_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.biometric_deletions
    ADD CONSTRAINT biometric_deletions_grant_fk FOREIGN KEY (agency_id, gallery_id, subject_id, grant_id) REFERENCES public.gallery_grants(agency_id, gallery_id, subject_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.biometric_deletions
    ADD CONSTRAINT biometric_deletions_subject_fk FOREIGN KEY (agency_id, gallery_id, subject_id) REFERENCES public.gallery_subjects(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_asset_fk FOREIGN KEY (agency_id, gallery_id, gallery_asset_id) REFERENCES public.gallery_assets(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_asset_index_states
    ADD CONSTRAINT face_asset_index_states_collection_fk FOREIGN KEY (agency_id, gallery_id, provider, provider_account_namespace, collection_id) REFERENCES public.face_collections(agency_id, gallery_id, provider, provider_account_namespace, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_collections
    ADD CONSTRAINT face_collections_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_provider_references
    ADD CONSTRAINT face_provider_references_index_state_fk FOREIGN KEY (agency_id, index_state_id) REFERENCES public.face_asset_index_states(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_provider_usage_logs
    ADD CONSTRAINT face_provider_usage_logs_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_sandbox_run_budgets
    ADD CONSTRAINT face_sandbox_run_budgets_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_search_matches
    ADD CONSTRAINT face_search_matches_asset_fk FOREIGN KEY (agency_id, gallery_id, gallery_asset_id) REFERENCES public.gallery_assets(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_search_matches
    ADD CONSTRAINT face_search_matches_session_fk FOREIGN KEY (agency_id, gallery_id, search_session_id) REFERENCES public.face_search_sessions(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_collection_fk FOREIGN KEY (agency_id, gallery_id, provider, provider_account_namespace, collection_id) REFERENCES public.face_collections(agency_id, gallery_id, provider, provider_account_namespace, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_consent_scoped_fk FOREIGN KEY (agency_id, gallery_id, subject_id, grant_id, consent_id) REFERENCES public.biometric_consents(agency_id, gallery_id, subject_id, grant_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_grant_fk FOREIGN KEY (agency_id, gallery_id, subject_id, grant_id) REFERENCES public.gallery_grants(agency_id, gallery_id, subject_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.face_search_sessions
    ADD CONSTRAINT face_search_sessions_selfie_scoped_fk FOREIGN KEY (agency_id, gallery_id, subject_id, grant_id, consent_id, temporary_selfie_id) REFERENCES public.temporary_selfies(agency_id, gallery_id, subject_id, grant_id, consent_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.galleries
    ADD CONSTRAINT galleries_linked_folder_fk FOREIGN KEY (agency_id, storage_connection_id, linked_folder_id) REFERENCES public.storage_linked_folders(agency_id, storage_connection_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.galleries
    ADD CONSTRAINT galleries_storage_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.gallery_assets
    ADD CONSTRAINT gallery_assets_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.gallery_assets
    ADD CONSTRAINT gallery_assets_object_version_fk FOREIGN KEY (agency_id, storage_object_id, current_version) REFERENCES public.storage_object_versions(agency_id, storage_object_id, version_number) ON DELETE RESTRICT;

ALTER TABLE ONLY public.gallery_grants
    ADD CONSTRAINT gallery_grants_subject_fk FOREIGN KEY (agency_id, gallery_id, subject_id) REFERENCES public.gallery_subjects(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.gallery_subjects
    ADD CONSTRAINT gallery_subjects_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.media_upload_intents
    ADD CONSTRAINT media_upload_intents_asset_fk FOREIGN KEY (agency_id, gallery_id, gallery_asset_id) REFERENCES public.gallery_assets(agency_id, gallery_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.media_upload_intents
    ADD CONSTRAINT media_upload_intents_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.media_upload_intents
    ADD CONSTRAINT media_upload_intents_gallery_fk FOREIGN KEY (agency_id, gallery_id) REFERENCES public.galleries(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.media_upload_intents
    ADD CONSTRAINT media_upload_intents_object_fk FOREIGN KEY (agency_id, storage_object_id) REFERENCES public.storage_objects(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_linked_folders
    ADD CONSTRAINT storage_linked_folders_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_notification_channels
    ADD CONSTRAINT storage_notification_channels_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_notification_channels
    ADD CONSTRAINT storage_notification_channels_folder_fk FOREIGN KEY (agency_id, storage_connection_id, linked_folder_id) REFERENCES public.storage_linked_folders(agency_id, storage_connection_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_object_versions
    ADD CONSTRAINT storage_object_versions_object_fk FOREIGN KEY (agency_id, storage_object_id) REFERENCES public.storage_objects(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_objects
    ADD CONSTRAINT storage_objects_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_sync_cursors
    ADD CONSTRAINT storage_sync_cursors_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_sync_cursors
    ADD CONSTRAINT storage_sync_cursors_folder_fk FOREIGN KEY (agency_id, storage_connection_id, linked_folder_id) REFERENCES public.storage_linked_folders(agency_id, storage_connection_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_sync_work_intents
    ADD CONSTRAINT storage_sync_work_intents_connection_fk FOREIGN KEY (agency_id, storage_connection_id) REFERENCES public.agency_storage_connections(agency_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.storage_sync_work_intents
    ADD CONSTRAINT storage_sync_work_intents_folder_fk FOREIGN KEY (agency_id, storage_connection_id, linked_folder_id) REFERENCES public.storage_linked_folders(agency_id, storage_connection_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.temporary_selfies
    ADD CONSTRAINT temporary_selfies_consent_scoped_fk FOREIGN KEY (agency_id, gallery_id, subject_id, grant_id, consent_id) REFERENCES public.biometric_consents(agency_id, gallery_id, subject_id, grant_id, id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.temporary_selfies
    ADD CONSTRAINT temporary_selfies_subject_fk FOREIGN KEY (agency_id, gallery_id, subject_id) REFERENCES public.gallery_subjects(agency_id, gallery_id, id) ON DELETE RESTRICT;
SQL;
