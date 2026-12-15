# Pixera Face Recognition Completion — G8.1 through G10

**READY FOR OWNER GOOGLE DRIVE TESTING — 15 December 2026.** G8.1 is complete offline. The isolated G9 application is running. Owner Google consent and Drive import are pending. There has been no paid provider operation or historical collection cleanup.

Windows checkout `C:\Users\brije\OneDrive\Desktop\Pixera\Pixera`, branch `face_recognition`, HEAD `753be490cd0c4b43d26d527d742cb9a0273146b3`. The G8 working tree was retained. No checkout, commit, push or merge. CLI PHP 8.4.28, Laravel 13.46.0 and Vite 8.3.8.

## G8.1 corrections

- The secure session supports POST and GET at `/api/v1/guest-shares/{shareReference}/biometric-erasure`. Requesting erasure requires a valid personalized grant, including after withdrawal. POST returns 202 and a private status location. Repeating it reuses the receipt. The gallery session is replaced by a status-only receipt. GET and session refresh return only access revocation, temporary selfie removal and verified erasure flags. The server checks agency, gallery, active lifecycle, subject, grant, digest, tenant generation and expiry. No public deletion or provider workflow ID is needed. A full-only grant cannot request personalized erasure.
- The transaction revokes the affected grant, cancels searches, erases applicable consent and requests file cleanup. A separate grant on the same subject retains its own data. The UI distinguishes removal of temporary files from verified provider deletion. Failed file cleanup remains retryable. No subject request automatically deletes shared gallery faces, a complete photo, a provider collection or Drive originals. Single-face erasure from a group remains blocked on provider capability and a reviewed policy. No subject-level remote completion is inferred from a local tombstone.
- Fresh provisioning binds the scoped ledger before a provider call, rejects protected names and refuses to adopt an existing remote sandbox collection. Indexing and search still require current gallery authorization, prepared and source hashes, quota and durable budget reservations. The configured adapter checks execution policy and the dispatched usage row. Search rechecks consent between detection and matching. The read-only connectivity command and latency probe cannot create, index or search.
- Owned cleanup has a separate gate for provider, namespace, exact verified local collection and generation, ledger run ID, agency and gallery. Expiry or disabled recognition cannot turn off ownership checks. The isolated commands check environment and database. Repeated cleanup reconciles the recorded request, with a single initial DELETE. Missing or ambiguous proof stays pending. Demo cleanup is scoped to the selected gallery. Mocked tests simulate the demo connection metadata on in-memory SQLite and exercise disabled deletion, expiry, unrelated targets and verified zero. No real demo data was changed.
- A signed completion webhook can trigger a status read only for the matching, verified collection and pending erasure. It cannot issue DELETE. Completion requires the provider's completed phase, verified zero, matching external collection, generation and acknowledged workflow. The repository locks the scoped rows and rejects both direct completion and attempts to use collection evidence for a subject. Unsolicited, mismatched and duplicate events cannot complete erasure.
- Compliance DELETE requires a pending collection request. Photo removal checks the job's agency, target and version against its stored intent and rechecks the provider photo against a superseded, excluded or unavailable asset. A stale exclusion job leaves an eligible photo alone. Ambiguous or reversible acknowledgements cannot confirm removal. A guest subject request grants no photo deletion authority.
- The adapter checks that the dispatched reservation belongs to the correct operation. A detection key cannot authorize collection search. Live search also requires its paired confirmed detection. A single accepted face must have one corresponding face entry. An empty list with positive counts stops search.
- Guest UI adds confirmation and status refresh. The gallery status reader works independently of write controls. Gallery Photos layout is unchanged. Detection regressions cover no face, multiple faces, quality rejection, successful matching dispatch, malformed response, confirmation failure, consent withdrawal during detection, request replay and exhausted quota.

## Phase status

| Phase | Source status | Automated evidence in this completion | Live verification | Remaining gate |
|---|---|---|---|---|
| A–E | Preserved. Existing architecture, provider adapter, persistence, Drive storage, synchronization and private image preparation remain in place. | Covered where selected by the face and Drive suites below. | Not repeated. | Keep accepted ADRs and tenant boundaries. |
| F | Preserved and hardened. Disabled imports retain durable pending intents; later gallery indexing requests release only eligible work. | Fake-provider regression covers import while disabled, later authorization, one eligible published/non-excluded asset, and exactly one processed intent. | No live Drive or provider call. | Owner must sign in with a synthetic Drive account and approve a bounded run. |
| G | Preserved. Secure grant, consent, search-session and personalized media flows remain in place. | Existing guest/selfie and frontend suites passed; this turn adds detector and readiness cases. | Authenticated synthetic studio and guest grant verified. Search results were mocked. | Owner must accept the mounted guest page with clearly labeled synthetic fixtures. |
| G1–G4 | Preserved. Idempotency, execution guards, queue routing and bounded sandbox checks remain. | Included in the 137-test face/media/Drive run. G4 guard and budget tests passed. | No sandbox execution. | A separate approved run ID, exact scope, checksums and owner/provider authorization are required. |
| G5 | Preserved. Historical synthetic-test record was not repeated. | No paid call was made. | Not re-verified in this completion. | Historical live evidence does not authorize another run. |
| G6–G7 | Preserved. Server telemetry and benchmark readiness remain; guest responses no longer expose provider model/timing details. | Included in the face/Drive suite; budget ceiling regression passed. | No live latency or accuracy measurement. | Run only with approved synthetic fixtures and provider limits. |
| G8 | Offline implementation complete for the defects below. | Face/Drive, frontend, PHPStan, Pint and build results are recorded below. | Not live-verified. | Owner visual acceptance, privacy approval and provider verification remain. |
| G9 | Isolated Drive runtime provisioned. | Matching IDs, 20 hashes, restricted tenant and Chrome preflight verified. | Login and Drive settings opened. Google redirect intercepted before external navigation. | Owner Google test, privacy gates, wallet and bounded run approval. |
| G10 | Benchmark and production gates documented; no target is claimed achieved. | Existing telemetry and benchmark tests passed in the face suites. | No fresh latency/accuracy benchmark. | Hold-out dataset, threshold approval, tenant PostgreSQL, queue/load and browser evidence required. |

## G8 changes

- Added explicit execution modes: `disabled`, `fake-provider`, `bounded-sandbox`, and `approved-live`. Staging and production both require explicit live approval, a reference, an approved threshold, and no sandbox-only encoding or threshold override. Unknown modes fail closed.
- Tightened sandbox checks around run identity, expiry, provider namespace, agency/gallery/disposable collection scope, original and prepared-image checksums, call counts, credits and ambiguity reconciliation. Existing durable usage accounting remains authoritative; the hard ceiling remains 10 index attempts, 5 search attempts and 1,395 credits. A future approved run must apply its tighter 1,209-credit proposal.
- Kept `.env`, `.env.example` and `.env.demo` recognition disabled at rest. Current local config resolves to `FACE_RECOGNITION_ENABLED=false`, provider `sightradar`, webhooks off, sandbox off, execution mode `disabled`, live approval false, threshold approval false, and database queue. No credential values are included here.
- Kept recognition processing behind fresh runtime/gallery authorization. Existing Drive imports can queue durable intents while recognition is off; a later Request Indexing action releases only eligible current gallery assets. The regression excludes hidden, unpublished and biometric-excluded items. New sync work still uses the existing Drive reconciliation pipeline. No live OAuth or Drive-backed transfer was run.
- Added SightRadar's documented `/v1/detect` adapter operation for live/sandbox selfie checks. Detection and direct search are separate billable operations; no search follows no-face, multi-face or quality rejection. Invalid/ambiguous results require reconciliation and are not blindly retried. The fake provider remains the offline test path.
- Readiness uses actual eligible/indexed/face/no-face/pending/failure counts. Partial search is represented only where indexed faces exist and reconciliation is clear. Search is blocked before charge if no searchable index exists. Provider truncation is preserved in the search response and guest UI; no cursor behavior is invented.
- Removed duplicate AI Search progress presentation and guest-facing billing/provider telemetry. Added honest disabled, authorization, processing, partial, no-index, provider-error and selfie-validation states. Browser timing stays local; server telemetry remains server-side.
- Bound the subject-erasure contract to an idempotent service and grant-scoped status. Consent withdrawal purges temporary selfies for that exact grant. This does not prove provider-side erasure: the durable deletion workflow still needs successful provider reconciliation and `verified_zero` before closure.
- No individual faceprint can be removed from a group photo under the provider's published deletion model; the provider delete unit is the photo. The policy for one subject withdrawing from a shared photo is unresolved. Do not claim subject erasure complete or automatically delete original Drive photos.
- Kept the required source scanner strict while narrowly recognizing the existing local `storage_path('app/private/tenancy-secrets')` fallback as a private path, not a credential. Added a regression that rejects a literal credential fallback for that setting.

### Deletion boundaries

| Operation | Meaning and current evidence |
|---|---|
| Temporary selfie cleanup | Separate local/private file cleanup; feature tests cover cleanup. |
| Consent withdrawal | Withdraws consent on that grant and purges its temporary selfies. The separate erasure request revokes gallery access. It does not delete every face in shared gallery originals. |
| Personalized search history | Separate persisted search-session operation; not equivalent to provider erasure. |
| Subject erasure | Idempotent request/status API is bound to the exact agency, gallery, subject and grant. Provider erasure remains unverified. Whole-collection evidence cannot complete a subject request. There is no approved individual-face provider workflow. |
| Photo/collection deletion | Existing provider deletion contracts and reconciliation remain separate operations. No historical or shared collection was touched. |
| Original photograph deletion | Not performed by biometric deletion. Drive originals remain under the existing media lifecycle. |
| One face from a group photo | Blocked pending an explicit privacy policy; provider's photo-level deletion removes all indexed faces from that photo. |

## Queue and tenant state

- Current local `QUEUE_CONNECTION=database`; `QueueRouting` maps logical queues to that connection locally and to dedicated Redis connections when Redis is the default. Face indexing uses `face-index`; webhooks use `face-webhooks`. Current global/webhook gates leave recognition inactive. Existing ordinary local worker command excludes face queues.
- Use only the isolated commands below after approval. The normal local worker must exclude the face queues.
- Database queue `retry_after` is 700 seconds in the current `.env`; Redis face-index retry is configured at 180 seconds, above the 120-second Horizon timeout. No worker or supervisor was started or changed for this completion.

## G9 live-test plan and external gates

### Proposed synthetic run 4df37622

The isolated studio and gallery use the same IDs as the ordinary local fixtures. The run, provider account mapping and new disposable collection are proposed. No transfer, live run, benchmark threshold, consent text or wallet operation has been approved. Keep real environments disabled. The private package under the Windows user's LocalAppData folder `Pixera/G9-4df37622` contains `manifest.json`, `G9-PROPOSAL.json`, the seven-file `drive-seven` folder, three separate `selfies`, ten rendered JPEGs and Chrome evidence. Nothing there belongs in source control. SHA-256 of the manifest is `ef7867431dc3f8ac26c42a48825ff3752f2433d852e922ceb3f3798d2e11a1d7`. SHA-256 of the proposal is `55b70b93588d593fb023d84c8bee69a490e48349a967630def24ab640a35faff`.

| Scope | Exact proposal |
|---|---|
| Run and authorization ID | `4df37622-ade7-4ad6-b810-1c82dd298087` |
| Expiry | `2027-01-15T12:00:00Z` (15 January 2027, 17:30 IST). An expired proposal requires fresh authorization. |
| Studio | Pixera G9 Synthetic 4df37622, `01a275c0-1232-7553-9566-4f0a82fe6879` |
| Gallery | G9 Synthetic Seven 4df37622, `01a275c2-0651-7381-870b-ea6181e7526c` |
| Provider namespace | `pixera-g9-synthetic-4df37622`. Confirm the private key belongs to that dedicated account. The namespace is an application label, not proof of wallet ownership. |
| Disposable collection | `pixera-g9-4df37622`. Require absence before creation. Existing or contested names stop provisioning. |
| Charge limits | 7 index attempts and 3 logical selfie attempts, each reserving detection and direct search together. Quota units are 7 index, 6 selfie operations and 1,209 credits. No extra retries. |

Nine recovered images passed the private demo fixture hashes. C's synthetic query image becomes a gallery portrait. D is a new fictional negative control. The actual Pixera rendering methods ran locally with outbound HTTP blocked. Gallery maximum edge 2048 and selfie maximum edge 1024, both JPEG quality 90. All ten original and ten rendered hashes were rechecked on disk on 15 December 2026. Both private JSON digests matched. Verify the download and public upload pipelines independently during the authorized test. Expected relevance comes from the synthetic labels.

| Files | Content | Expected for A |
|---|---|---|
| p01, p02 | A, two clear views | Both |
| p03, p04 | B and C separately | Neither |
| p05 | A and B together | Once |
| p06 | Rotated soft A | Once |
| p07 | Empty venue | No face, no match |

Run the daylight A query first. Expect p01, p02, p05 and p06 exactly once each. Negative D should match none. Challenging A has the same four relevant photos. Record any quality rejection or miss separately. The manifest contains individual file names, lengths, SHA-256 pairs and expected results. No gallery file may be substituted for a query.

### Current G9 runtime — 15 December 2026

**READY FOR OWNER GOOGLE DRIVE TESTING.** The Windows launcher and protected credentials are private to this machine. All examples below use PowerShell on the same Windows account. The local application, demo and original environment files are unchanged by this preparation. Keep the ordinary development server off port 8000 while G9 is running.

- The existing PostgreSQL 18.6 central database is `pixera_sandbox` on `127.0.0.1:5432`, reached as `pixera_sandbox_user`. This dedicated central role owns the sandbox and has no superuser, role creation or database creation privilege. It is not a production role. All 18 outstanding forward migrations were applied under separate approval. No migrations remain pending. Two previous galleries, eight prior assets, the old budget row and 11 historical usage rows remain. No legacy import or ledger reset ran.
- Pixera registration created one synthetic owner and agency with the proposed ID. Email verification was set locally for that synthetic account. The dedicated provisioning job created only `pixera_tenant_ed710d8565b84248aca53d42ad3c69d9`, generation 1, schema 5, ready. Its role `pixera_tr_ed710d8565b84248aca53d42ad3c69d9` has no superuser, database, role or schema creation privilege. Short-lived encrypted provisioning references were removed. The tenant has one published G9 gallery, matching both proposed IDs. Its Full Gallery option is on, downloads and biometric flags are off. No previous OAuth grant or application key was copied. No revised proposal was needed.
- Private runtime root is `%LOCALAPPDATA%\Pixera\G9-4df37622\runtime` with a Windows owner-only ACL. This includes `storage\app\private`, logs, cache, tenant secrets and a DPAPI-protected login in `G9-Login.clixml`. The launcher explicitly loads `.env.sandbox` with its existing key. For Drive only it uses the documented local application mode so the configured HTTP loopback OAuth callback is permitted. It reads the existing Google client settings from the ordinary environment without changing that file. It uses a separate session cookie, database queue and cache prefix. The recognition web and console processes use the sandbox application mode.
- Drive-only preflight confirmed all recognition switches off, execution disabled, no provider key in the resolved configuration, and no queued face jobs. Native Windows PHP serves only `127.0.0.1:8000`. One worker handles `drive-sync,media-processing,media-cleanup` and a dedicated loop calls `media:reconcile-drive` every 15 minutes. The initial pass exited successfully with no connected account. No general scheduler, provisioning or face worker is running for G9.
- Installed Chrome authenticated successfully, opened [the studio's Drive settings](http://127.0.0.1:8000/settings/google-drive) and [the gallery](http://127.0.0.1:8000/galleries/01a275c2-0651-7381-870b-ea6181e7526c). The Connect request returned 201. Browser interception stopped navigation before Google. The authorization request contained PKCE S256 and the configured callback `http://127.0.0.1:8000/api/v1/integrations/google-drive/callback`. Provider-side registration, consent and token exchange still require the owner's login. Private captures are `runtime/g9-settings.png` and `runtime/g9-gallery.png`.
- The isolated runtime exposed a quota and cleanup guard comparing the media tenant's database name to the central sandbox name. The check now verifies the actual central connection and requires a fresh, matching tenant service selection. An actual sandbox preflight rejected a foreign agency and stopped at disabled recognition for the right agency. No quota or provider call resulted. The G4 and Drive workflow selections passed 13 tests with 299 assertions. PHPStan level 5 and Pint passed. Earlier G8.1 results below remain historical.

### Owner Drive test

1. Open [Pixera login](http://127.0.0.1:8000/login) in a fresh Chrome Incognito window and keep this origin throughout. In PowerShell run the login helper below. It replaces the clipboard. Keep clipboard history and sync off, paste only into the local Pixera form, then follow its prompt to clear the clipboard. Never paste credentials into chat.
2. Under [Settings → Google Drive](http://127.0.0.1:8000/settings/google-drive) choose **Connect Google Drive**. Use only the dedicated Google test account. Complete 2FA and consent yourself. Check the returned account before continuing. Stop if the redirect or account differs.
3. Create a private My Drive folder named **Pixera G9 Synthetic 4df37622** and upload only the seven originals from `drive-seven`. Exclude selfies, prepared images, manifests and screenshots. In [G9 Synthetic Seven](http://127.0.0.1:8000/galleries/01a275c2-0651-7381-870b-ea6181e7526c) open Photos, select the exact folder, link it and import. Leave recognition off.
4. Confirm seven current photos and private thumbnails. Repeat the unchanged sync and confirm no duplicate or new version. Allow the next due reconciliation and inspect its UTC timestamp and intent status. The loop checks every 15 minutes with application jitter, so two intervals may be needed. Do not infer synchronization from an empty successful pass.

```powershell
$g9 = Join-Path $env:LOCALAPPDATA 'Pixera\G9-4df37622'
$rt = Join-Path $g9 'runtime'
pwsh -NoProfile -File "$rt\login.ps1"
explorer.exe "$g9\drive-seven"
```

After import, run the checks below. Verification requires seven distinct current assets, both private thumbnail sizes for each, exactly one pending indexing request per current version, and no previous provider processing. It uses the authenticated Pixera Drive adapter to download each original into private temporary storage, compares its SHA-256 to the manifest, and removes the temporary copy. A matching result writes a version-bound receipt. Pre-import verification correctly stopped on zero assets. No actual downloaded checksum, duplicate test or scheduled Drive delta has passed yet.

```powershell
php "$rt\g9.php" status
Get-Content "$rt\storage\logs\drive-interval.log" -Tail 3
php "$rt\g9.php" verify
```

If the computer restarts, use `pwsh -NoProfile -File "$rt\start.ps1" drive` only while port 8000 is free. To stop just these G9 processes, let the queue drain, close the G9 tabs and run `pwsh -NoProfile -File "$rt\stop.ps1"`. Do not start an ordinary worker against the sandbox.

### Separately authorized recognition commands

Do not run these during the Drive test. Require a successful import receipt, a current expiry, Google transfer clearance, privacy approval, provider mapping, wallet permission and explicit authorization for this exact run. The private launcher validates the proposal and manifest hashes, reads the ISO expiry directly, selects the tenant and applies the reviewed process settings. Setting an environment variable is not owner consent.

The sandbox uses the same configured SightRadar key as the ordinary environment. The previous namespace differs from the proposal. Verify ownership of the account behind the key and its mapping to `pixera-g9-synthetic-4df37622` before activation. Neither a namespace label nor a wallet balance establishes this. Use the official dashboard to confirm no concurrent spend or automatic recharge, adequate funds and that `pixera-g9-4df37622` is absent. Refuse an occupied name. Pixera also checks the exact collection with GET before fresh creation and rejects pre-existing collections and conflicts. Never adopt, overwrite or delete one.

Run in a new PowerShell window on this computer after approval. Close Drive tabs and finish queued work first. Each nonzero exit is a stop condition.

```powershell
$g9 = Join-Path $env:LOCALAPPDATA 'Pixera\G9-4df37622'
$rt = Join-Path $g9 'runtime'
pwsh -NoProfile -File "$rt\stop.ps1"
if ($LASTEXITCODE) { throw 'Drive runtime is still active' }
$env:PIXERA_G9_APPROVED_RUN = '4df37622-ade7-4ad6-b810-1c82dd298087'
php "$rt\g9.php" wallet
if ($LASTEXITCODE) { throw 'Read-only provider verification failed' }
```

The wallet action invokes `face:verify-connectivity --authorize-live-readonly`. Record the balance privately. Check it against the processing and storage allowance before proceeding. Do not top up. After confirming the provider account, collection absence and live owner approval, start only the isolated recognition web process.

```powershell
pwsh -NoProfile -File "$rt\start.ps1" recognition
if ($LASTEXITCODE) { throw 'Recognition preflight failed' }
```

Sign back in to the same gallery. Under Settings enable **AI selfie search (Find My Photos)** and **Authorize biometric indexing** only for the approved gallery. Save. Prepare the durable quota before requesting indexing.

```powershell
php "$rt\g9.php" quota
if ($LASTEXITCODE) { throw 'Quota preparation stopped' }
```

The quota action invokes `face:prepare-sandbox-quota` inside the selected tenant. Require limits of seven index calls, six selfie operations and 1,209 credits, preserving previous usage. In AI Search choose **Request indexing** once. Require seven fresh face-index jobs. Start the worker once.

```powershell
php "$rt\g9.php" face-worker
if ($LASTEXITCODE) { throw 'Inspect the run without retrying' }
```

This calls `queue:work database --queue=face-index --sleep=2 --tries=1 --timeout=120 --stop-when-empty --max-jobs=7` with a single-attempt policy. Check all seven outcomes and the wallet before proceeding. Stop on unexpected charges, ambiguity, failed work, a different count or expiry. Never recycle a ledger.

Use a fresh personalized guest link for this gallery. Complete the approved consent flow in **Find My Photos**. Run the following PowerShell command to open the three private selfie files in Explorer. Select each file through the guest picker and submit once in this order. There is no headless consent bypass.

```powershell
explorer.exe "$g9\selfies"
```

| Guest submission | Expected result |
|---|---|
| `selfie-a-daylight.jpg` | p01, p02, p05 and p06 exactly once each |
| `selfie-d-negative.png` | Zero matching photographs |
| `selfie-a-challenging.jpg` | Record detection, quality and actual matches against the same A relevance set |

Each logical attempt reserves 186 credits for detection and direct collection search. Unused search amounts stay reserved on rejection, cancellation or ambiguity. No retries. Measure end-to-end latency including detection.

### Shut down and reconcile only the G9 collection

Close the guest and studio tabs and wait for in-flight requests to finish. Stop the isolated web process first. Cleanup loads the original identity with processing, Drive and detection disabled, including after expiry. It requires a verified owned collection. Skip provider cleanup if nothing was provisioned. Escalate uncertain creation rather than claiming ownership.

```powershell
pwsh -NoProfile -File "$rt\stop.ps1"
if ($LASTEXITCODE) { throw 'Processing must stop before cleanup' }
php "$rt\g9.php" cleanup
```

The cleanup action invokes `face:cleanup-sandbox` inside the matching tenant. If pending, repeat only `php "$rt\g9.php" cleanup` at a reasonable polling interval. Do not manually resend DELETE. Require completed phase, verified zero, exact collection and matching acknowledged workflow. Verify local deletion, zero counts, revoked grants, inaccessible matches and private selfie cleanup. A 202, timeout, 404, soft deletion or webhook notification alone is insufficient. Preserve Drive originals and every historical collection including `pixera-test-event-001`. After reconciliation record final wallet and storage deltas and close the isolated shell.

```powershell
php "$rt\g9.php" wallet
Remove-Item Env:PIXERA_G9_APPROVED_RUN
```

The operator commands were checked against source. The live provider, quota creation, paid jobs, guest searches, cleanup and verified-zero operations have not been executed.

### Processing cost proposal

SightRadar's published real-time rate is 93 credits per index, detect or direct collection-search photo; one credit is USD $0.00001. See [billing and credits](https://sightradar.com/docs/billing), [index photo](https://sightradar.com/docs/api/faces/index-faces-from-a-photo), [detect faces](https://sightradar.com/docs/api/faces/detect-faces) and [search a collection](https://sightradar.com/docs/api/faces/search-a-collection). The proposal is seven index calls plus three detect and three search calls: **1,209 credits = USD $0.01209 processing cost**. This is lower than the existing 1,395-credit hard cap. It assumes no extra call, retry or replay with a new idempotency key. Do not auto-recharge. The API credit ceiling does not include face-vector storage.

Published storage is USD $6 per million stored faces per month ([pricing](https://sightradar.com/pricing)) and is charged daily ([billing details](https://sightradar.com/docs/billing)). If the fixture check confirms exactly seven indexed face vectors and storage lasts no more than one full month, reserve USD $0.000042 for storage, giving a one-month proposal of **USD $0.012132** before any taxes or other account charges. The provider says soft-deleted collection data remains during a seven-day grace period and still bills ([deletion policy](https://sightradar.com/trust)); permanent cleanup must be verified. If fixture counts, retention or account settings differ, stop and recompute the proposal before any live call.

Provider limits rechecked 2026-12-14 in [SightRadar authentication and limits](https://sightradar.com/docs/authentication): 50 requests/second per key, 10 concurrent in-flight calls per account, 30 MB encoded image cap. The proposed 2 indexing / 6 search / 2 headroom allocation stays within 10, but is not a measured load result. Reconfirm on the day of the separately approved test.

External approval remains pending. Record the approved purpose, exact data recipients, withdrawal route, access restrictions, retention period for each copy, deletion deadlines and escalation owner before transfer. Confirm the Google Limited Use disclosure, minimum necessary scopes and any applicable restricted-scope verification or assessment. Do not use the data for unrelated analytics or model training. Never infer consent to biometric processing from a Drive grant. A photo-level provider deletion removes every indexed face for that photo. Individual erasure from group photographs remains unresolved. Google's [API Services User Data Policy](https://developers.google.com/terms/api-services-user-data-policy) requires clear, prominent and timely disclosure of what user data is accessed, used, stored or shared; permitted transfers are limited to providing or improving a prominent user-facing feature with consent. [Drive API scope guidance](https://developers.google.com/workspace/drive/api/guides/api-specific-auth) lists restricted scopes and additional requirements when restricted data is stored or transmitted by a server. A Google OAuth grant alone does not approve transfer of Drive photos to a biometric processor. SightRadar's [published trust commitments](https://sightradar.com/trust), [terms](https://sightradar.com/terms) and [DPA](https://sightradar.com/dpa) put lawful basis and consent responsibility on the customer; verify the applicable signed DPA, retention/deletion behavior, consent wording, provider scope and Google restrictions before transmission. The requested scope set includes restricted `drive.readonly` as well as `drive.file`. Check verification eligibility, any applicable security assessment and the [Workspace API user data policy](https://developers.google.com/workspace/workspace-api-user-data-developer-policy). Confirm separate prominent disclosure and permission for transfer to SightRadar. No privacy or legal approval is recorded here.

### Acceptance evidence still required

- Owner completes Google sign-in, 2FA and consent manually; verify one synthetic Drive connection, folder link, nested folder, multi-photo upload/import, scheduled sync, duplicate handling and private thumbnails.
- Approve a fresh synthetic manifest and checksums, disposable collection, bounded run ID, exact 1,209-credit processing limit, any storage reserve, and a no-auto-recharge wallet setting. Approve SightRadar terms/DPA and biometric disclosures before transfer.
- Run only the approved test. Record seven Drive originals, indexing and no-face outcomes, the three queries, expected/missed/false matches, provider usage, cross-gallery isolation, original download authorization, selfie cleanup, collection deletion and verified-zero status.
- Do not infer production accuracy from three queries or this seven-photo set.

## G10 benchmark and production gates

- Retain server measurements for queue wait, Drive read, image preparation, provider phases including standalone detection latency and collection search latency, persistence, end-to-end indexing, selfie preparation, capacity wait, DNS/TCP/TLS, provider response, JSON parse, deduplication, database matching, first authorized page/thumbnail and browser-visible result. Mark fresh versus cached response. Do not expose provider telemetry to guests.
- Accuracy plan: separate calibration and held-out identities; cover individual/group, distant/small, blur, side views, partial occlusion, low light, makeup, glasses and negative identities. Report TP/FP/FN, precision, recall, detection and quality rejects, sample sizes and uncertainty. Aspirational targets remain 99.9% precision and 98% recall; the 0.45 threshold is not approved.
- Speed plan: compare cold/warm, repeated/unique selfies, 512/768/1024 encodings, gallery size, concurrency, provider latency, DB mapping, thumbnails and browser render. Historical 3.99–16.26 second first-page observations do not establish the desired fresh-search P95 of at most two seconds.
- Production remains blocked on signed provider terms, approved consent and threshold, tenant PostgreSQL isolation tests, queue capacity/load, retry and reconciliation evidence, monitoring/wallet exhaustion behavior, retention and erasure, backup/recovery, staging gates, owner browser acceptance and explicit production activation. Nothing was deployed.

## G8.1 verification

| Check | Evidence |
|---|---|
| Face recognition feature and unit tests, media and Google Drive integration | 137 passed, 1,453 assertions, HTTP fakes. |
| Guarded PostgreSQL | Eight recognition tests passed with 117 assertions. Two tenant isolation tests passed with 24 assertions. No failures or skips in these two selections. |
| Frontend | 229 Node tests passed, serial. Production Vite build passed in 2.26 seconds. Gallery detail chunk 29.78 kB, 9.39 kB gzip. |
| Full Pest | 842 total, 818 passed, 24 skipped, 4,640 assertions, zero failures or errors. The separately guarded database run is reported independently. |
| Static and packaging checks | PHPStan level 5 zero errors, Pint clean, Composer valid, locked dependency audit clear. Packagist warned that Composer itself is outdated and missing security fixes. No tool upgrade was performed. Export regression passed 422 checks. Parent link tested. File symlink fixture unavailable under host privileges. Final scanner, diff and ZIP evidence accompany delivery. |

The baseline reproduced 799 passing, 12 failures, one error and 24 skipped. Existing tests sent unsupported expense currency fields, requested USD under an INR-only creation contract, expected new quotations to generate two dated instalments despite an empty calculated schedule, or omitted required phones. The repairs use valid registration and expense payloads, assert unsupported currencies fail, and seed historical USD and agreed two-instalment snapshots only in test storage. Existing payment, overdue, authorization and separation assertions remain. No production finance or identity validation changed.

The Windows disposable runner used PostgreSQL 18.6 at 127.0.0.1 port 62081 on 15 December 2026, database `storix_testing`, nonprivileged test role `pixera_central_runtime`, SCRAM and the disposable database marker. The runner tested separate tenant databases for media routing, guest capabilities and stale media jobs before running the historical recognition persistence suite. Its approval is process-only. The legacy guard stayed off. Prior attempts exposed Windows socket quoting, backup root separator, authorization fixtures and disposable cache permission issues. All temporary clusters stopped and their private directories were removed. Both races passed, including 10 index plus 5 single-operation reservations at 1,395 credits and a separate 7 index plus 3 paired attempts at 1,209 with two excess workers blocked. This evidence covers those paths only. Live biometric processing across customer tenants remains unverified.

### Chrome evidence

These 14 December captures are historical. The G9 runtime section above records the new 15 December Chrome checks. Installed Chrome, native Laravel, real synthetic registration, local captured verification, login and owner-approved scoped provisioning succeeded. Verified dashboard → Galleries → new synthetic gallery → AI Search, with one status card and one authorized status read reporting 0 eligible and 0 indexed. Published the empty gallery and issued a view-only Full Gallery grant. Verified fragment removal and session refresh. Rechecked on the main loopback origin after it became available. Recognition and biometric indexing authorization stayed off. No external Google or SightRadar traffic was required.

Screenshots are private. `loopback-ai.png`, `loopback-ai-mobile.png`, `loopback-full-gallery.png` and `loopback-full-gallery-mobile.png` are real application captures. Screens beginning with `fixture-` show the mounted UI with labeled browser API fixtures. These cover authorization required, partial indexing (4 indexed of 7, 2 pending, 1 processing), Request indexing and Pause controls, consent, file selection and preview, loading, no face, multiple faces, no match, four matching tiles and privacy request/status. They establish presentation only. Live images, actual provider counts, real paid searches, Google sync and owner visual sign-off remain pending.

## Changed files

Modified files including the initial G8 changes

```text
.env.example
app/Modules/FaceRecognition/Contracts/BiometricDeletionRepository.php
app/Modules/FaceRecognition/Contracts/BiometricTempCleanup.php
app/Modules/FaceRecognition/Contracts/FaceRecognitionProvider.php
app/Modules/FaceRecognition/DTOs/DeletionStatusResult.php
app/Modules/FaceRecognition/Http/Controllers/GuestSelfieSearchController.php
app/Modules/FaceRecognition/Jobs/ProcessFaceWebhookJob.php
app/Modules/FaceRecognition/Providers/FaceRecognitionServiceProvider.php
app/Modules/FaceRecognition/Repositories/EloquentBiometricDeletionRepository.php
app/Modules/FaceRecognition/Repositories/EloquentConsentLifecycle.php
app/Modules/FaceRecognition/Services/BiometricApprovalPolicy.php
app/Modules/FaceRecognition/Services/BoundedSandboxGuard.php
app/Modules/FaceRecognition/Services/DemoGalleryLifecycleService.php
app/Modules/FaceRecognition/Services/FaceCollectionManager.php
app/Modules/FaceRecognition/Services/FaceIndexingService.php
app/Modules/FaceRecognition/Services/GalleryFaceSearchService.php
app/Modules/FaceRecognition/Services/Providers/FakeFaceRecognitionAdapter.php
app/Modules/FaceRecognition/Services/Providers/SightRadarAdapter.php
app/Modules/FaceRecognition/Services/TemporarySelfieCleanupService.php
app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBackupRecovery.php
app/Modules/MediaAndGalleries/Http/Controllers/FaceIndexingController.php
app/Modules/MediaAndGalleries/Http/Controllers/GuestShareController.php
app/Modules/MediaAndGalleries/Jobs/ProcessFaceIndexIntentJob.php
app/Modules/MediaAndGalleries/Jobs/ProcessFaceRemovalIntentJob.php
app/Modules/MediaAndGalleries/Routes/api.php
app/Modules/MediaAndGalleries/Services/FaceIndexingIntentPreparer.php
config/face_recognition.php
docs/PIXERA-MVP-COMPLETION.md
phpunit.xml
resources/js/App.vue
resources/js/features/administration/components/FaceIndexingProgressCard.vue
resources/js/features/galleries/pages/GalleryDetailPage.vue
resources/js/features/guestGallery/pages/GuestGalleryPage.vue
resources/js/services/guestGalleryApi.js
resources/js/services/storageApi.js
routes/console.php
scripts/source-export-policy.ps1
scripts/test-source-export.ps1
scripts/test-tenant-postgres.php
tests/Feature/CashBookTest.php
tests/Feature/Modules/FaceRecognition/FaceRecognitionConfigTest.php
tests/Feature/Modules/FaceRecognition/FaceRecognitionPersistenceTest.php
tests/Feature/Modules/FaceRecognition/PhaseFFaceIndexingPipelineTest.php
tests/Feature/Modules/FaceRecognition/PhaseG2ReadinessAndQueueTest.php
tests/Feature/Modules/FaceRecognition/PhaseG3ReadinessAndConnectivityTest.php
tests/Feature/Modules/FaceRecognition/PhaseG4WindowsSandboxReadinessTest.php
tests/Feature/Modules/FaceRecognition/PhaseG6PerformanceAndTelemetryTest.php
tests/Feature/Modules/FaceRecognition/PhaseG7BenchmarkReadinessTest.php
tests/Feature/Modules/FaceRecognition/PhaseGSelfieSearchAndDeliveryTest.php
tests/Feature/Modules/IdentityAndOrganizations/DemoLocalVerificationTest.php
tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleTest.php
tests/Feature/Modules/IdentityAndOrganizations/PlatformAdministrationTest.php
tests/Feature/Modules/MediaAndGalleries/GoogleDriveOAuthAndWorkflowTest.php
tests/Feature/Modules/MediaAndGalleries/GuestShareSecurityTest.php
tests/Feature/PaymentLedgerTest.php
tests/Feature/Postgres/FaceRecognition/MediaAndFacePersistenceTest.php
tests/Frontend/guestGallery.test.js
tests/Frontend/storageSettings.test.js
tests/Pest.php
tests/Support/TenancyPostgresEnvironment.php
tests/Unit/Modules/FaceRecognition/FakeFaceRecognitionAdapterTest.php
tests/Unit/Modules/FaceRecognition/SightRadarAdapterTest.php
```

Added:

```text
app/Modules/FaceRecognition/DTOs/FaceDetectionResult.php
app/Modules/FaceRecognition/Enums/RecognitionExecutionMode.php
app/Modules/FaceRecognition/Services/EloquentBiometricDeletionService.php
docs/FACE-RECOGNITION-COMPLETION.md
```

## Current status summary

- Offline implementation: completed for the bounded changes listed above.
- The isolated Google Drive test is ready for the owner. Live recognition awaits separate approval.
- Production remains blocked. No accuracy or latency target has been met by this evidence.
- The prior G8.1 ZIP predates the G9 tenant guard correction and this update. The private G9 runtime, credentials and fixtures remain outside the repository.
