# Pixera proposed provider-neutral face recognition

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Q-10 selected interpretation — pending joint approval

URS §6 names a Python Face Recognition Service; its wording is unchanged. Richa selected Q-10 Option A: Python is a commercially licensed self-hosted benchmark candidate and optional service boundary, not a mandatory production provider. This interpretation is recorded in [addendum v1.0](../requirements/urs-addendum-v1.0.md#q-10-interpretation-and-adr-005), **PENDING JOINT APPROVAL**. No Brijesh acceptance is implied.

ADR-005 remains unchanged and requires AWS Rekognition versus commercially licensed self-hosted Python comparative evaluation before a production choice. Q-11 methodology/datasets/thresholds and Q-12 consent/legal/retention remain deferred/pending. Richa's interpretation is not evidence that either candidate is suitable, that evaluation occurred, or that production/real-data processing is authorized.

## Scoped processing architecture

```mermaid
flowchart LR
  Grant["Verified guest or registered resource context"]
  Consent["Active consent and retention policy"]
  Input["Validated temporary selfie"]
  Job["Agency and gallery scoped search job"]
  Port["Provider neutral detect index search delete ports"]
  AWS["AWS benchmark adapter"]
  Python["Licensed Python benchmark adapter"]
  Filter["Validate mapping and current gallery access"]
  Results["Bounded authorized match resources"]
  Grant --> Consent
  Consent --> Input
  Input --> Job
  Job --> Port
  Port --> AWS
  Port --> Python
  Port --> Filter
  Filter --> Results
```

The two adapter arrows represent benchmark alternatives, not automatic dual-processing of real client data. Production processing stays disabled until a provider is approved. M06 authorizes the gallery and supplies opaque asset sources; M07 owns consent/selfie/index/search/deletion lifecycle. Keys and mappings include agency, gallery, asset, provider/model and index generation, plus stable subject and originating G/R authorization for personal inputs/results. Never search a global cross-agency collection or return raw embeddings/provider payloads to clients.

Reauthorize at enqueue, processing completion and result read; revoked/expired gallery grants or withdrawn consent deny results and initiate approved cleanup. Gallery expiration does not delete original photographs (URS-071). Temporary selfies/face information follow a separate approved deletion policy, including provider deletion and retryable cleanup evidence. A queued/failed search cannot fall back to unrestricted gallery contents. Full Gallery is a distinct authorized mode explicitly permitted by URS-053.

Proposed processing states: queued, running, succeeded, failed, cancelled, expired. Business-facing no-face/no-match/low-confidence outcomes are distinct from transient failures; uncertain matches and repeated selfies are handled under Q-11, not guessed thresholds. Jobs are idempotent per gallery/input/index generation and honor configured cost/time limits.

## Fair benchmark proposal — no execution claimed

1. Pre-register a consented or synthetic evaluation dataset, representative group/individual photographs, labels and splits; prevent same-person leakage between calibration and held-out evaluation where measuring generalization. Include separate strata for small faces, blur, lighting, pose, occlusion and capture device. Record inclusion/exclusion rules and demographic evaluation appropriate to the approved dataset.
2. Compare detection separately from identification/search. Count undetected faces and quality rejections, not just accuracy among accepted large faces. Report group-photo face coverage, small-face recall, bounding-box/detection quality, precision, recall, false-match and false-non-match rates with denominators and uncertainty/sample counts.
3. Use equivalent input sizes and galleries. Document each provider's preprocessing and calibrate thresholds on the same development split to a common approved operating goal; numerical similarity scores across providers are not interchangeable. Freeze thresholds before held-out evaluation.
4. AWS SearchFacesByImage detects the largest input face; an all-face group-photo pipeline needs explicit detection/cropping or indexing/search handling, not a naive one-face call compared against multi-face Python detection. Follow the [official AWS operation contract](https://docs.aws.amazon.com/rekognition/latest/APIReference/API_SearchFacesByImage.html). Recheck supported operations before implementation.
5. Measure end-to-end and stage p50/p95/p99 latency, cold/warm behavior, requests/images/faces per second, queue delay, bounded concurrency, timeouts and failure/retry rates. Record CPU/GPU/memory, model versions, hardware, service region and network/transfer assumptions.
6. Compare full costs at the same workload: calls, indexing/search, storage/transfer, compute/GPU, capacity reserve, operations/patching, deletion, monitoring and commercial licenses. Normalize cost per workload and report sensitivity to volume; do not claim self-hosting is free.
7. Before admitting the Python candidate, verify commercial rights for model weights/code, redistribution/hosting and dependencies. Legal/privacy reviewers must approve processing regions, retention/deletion, provider terms and real-data use. No model/license is selected here.
8. Owners approve dataset, acceptable false matches/recall, quality strata, performance/cost ceilings and release recommendation. Either or both candidates can fail. Keep evidence, versions and repeatable procedures; no benchmark has been performed by Phase 0.4 documentation.

Planned tests: no/withdrawn consent, wrong agency/gallery, stale provider mapping, expired/revoked grant, small-face/group/blur strata, no-match/false-match handling, duplicate/out-of-order jobs and complete biometric deletion across DB/object/provider boundaries. See [privacy/NFR proposals](security.md), [database](database-design.md), [workflows](../requirements/business-workflows.md) and [traceability](../requirements/requirement-traceability.md).

## Proposed subject isolation and deletion fencing

Scope inputs/results to agency, gallery, stable recipient/subject, originating authorization kind+ID (guest or account resource grant), active consent and index/lifecycle generation. Recheck before dispatch, before persisting completion and before every result/asset/selection read. Another grant in the same gallery does not inherit private biometric state. Personalized access must constrain direct downloads and selections as well as listings; Full Gallery remains a separately authorized URS-053 mode.

Withdrawal/deletion fences in-flight work using a monotonic lifecycle generation. Track provider attempts and late-created artifacts; stale callbacks cannot publish results and must trigger purpose-limited cleanup. Record deletion complete only after approved database/object/provider evidence and outstanding-attempt/capability conditions are satisfied. Cleanup continues when the user grant expires; a verified post-expiry privacy request process remains Q-12. Do not claim immediate remote erasure or revocation of bytes already downloaded.

## Reconciled evaluation and registered-client boundary

Both guest and registered clients must supply a currently authorized gallery/subject context through M06 before consented processing. A global login, identity link or face similarity never establishes that authority. Recheck consent, publication, originating authorization/lifecycle and index generation on dispatch, completion, result/byte/selection use; linking cannot inherit private biometric history automatically. Nonmember registered resource access remains conditional on ADR-004 clarification.

The existing proposed benchmark covers detection versus matching accuracy, false matches/nonmatches, small/blurred/group faces, gallery scope, consent and deletion, end-to-end latency/throughput/scalability, provider privacy/data residency, full operational cost and commercial model/software/dependency licensing. Evaluate AWS region/processing terms and Python hosting/model licenses under reviewed Q-12/Q-18 arrangements, whether platform-owned or agency-owned. Dataset size/composition, thresholds and numeric ceilings are not approved. No model, Python package, AWS resource, benchmark or production provider is installed, run or selected.
