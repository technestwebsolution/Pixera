# ADR-005: Provider-Neutral Face Recognition Benchmark

- Status: Accepted
- Date: 2026-11-22

## Context

Face recognition is a proposed capability, but no provider has been selected and no benchmark has been performed. Pixera must compare AWS Rekognition with a commercially licensed self-hosted Python model before making a production-provider decision. The comparison must reflect the real operating conditions, including group photographs and difficult image quality, rather than relying on a vendor demo or a single accuracy number.

## Decision

Pixera will define a provider-neutral face recognition interface and benchmark AWS Rekognition against at least one commercially licensed self-hosted Python model. The production provider remains unresolved until the benchmark, security review, privacy review, operational review, and licensing review are complete.

The adapter boundary must separate image acquisition, face detection, face representation or matching, confidence thresholds, provider errors, observability, and business decisions. Provider-specific response shapes and SDKs must not leak into domain workflows. A provider may return candidate matches and evidence; application policy decides whether a match is acceptable.

The benchmark dataset and protocol must include individual and group photographs, small faces, blur, varied lighting and pose, occlusion, demographic diversity appropriate to the intended use, and representative capture devices. It must measure detection quality, precision, recall, false matches, false non-matches, threshold behavior, latency, throughput, failure modes, resource usage, total cost, data handling, and commercial licensing obligations.

## Alternatives considered

- Select AWS Rekognition immediately without a comparative benchmark.
- Select a self-hosted model immediately based on an offline accuracy result.
- Build business workflows directly against one provider's SDK.
- Defer provider neutrality until after production integration.

## Reasons for the decision

A fair, repeatable comparison reduces vendor lock-in and makes accuracy, privacy, operational, cost, and licensing trade-offs explicit. A provider-neutral boundary allows the benchmarked options to be tested without rewriting the business workflow and preserves the ability to reject both options if they fail requirements.

## Consequences

The project must invest in a governed evaluation dataset, repeatable test harness, adapter implementations, and review of results. Benchmark results will be environment- and dataset-dependent and must not be generalized beyond their documented scope. Self-hosting adds infrastructure, patching, model-serving, capacity, and incident-response responsibilities; AWS introduces service dependency, network/data-transfer considerations, and usage-based cost.

## Security considerations

Face data is sensitive personal data. Establish lawful purpose, consent or another approved basis, retention and deletion rules, access controls, audit logging, encryption, redaction, and incident response before processing real data. Use de-identified or synthetic data for development where possible, restrict benchmark access, document AWS regional/data-processing behavior, review the Python model's license and supply chain, and do not store raw images or biometric templates longer than necessary. False matches and false non-matches must be treated as safety and fairness risks, not merely performance defects.

## Implementation guidelines

- Define a provider-neutral contract for detection, comparison, confidence, errors, and health/capability reporting.
- Keep AWS and self-hosted Python integration behind separate adapters.
- Pre-register the benchmark dataset, labels, splits, thresholds, metrics, hardware, software versions, and test procedure.
- Report group-photo detection, small-face recall, blur sensitivity, precision, recall, false-match rate, false-non-match rate, p50/p95/p99 latency, throughput, error rate, and resource usage.
- Measure cost using documented request volume, storage, transfer, hosting, GPU/CPU, maintenance, and licensing assumptions.
- Test representative concurrency and degraded conditions, and record model/provider versions so results are reproducible.
- Require security, privacy, legal/licensing, and product review before selecting a production provider.
- Do not claim benchmark completion or production suitability until evidence is recorded and approved.

## Open questions

- What exact face-recognition use cases, decision thresholds, and human-review paths will the URS require?
- Which commercially licensed self-hosted Python model and license terms will be evaluated?
- What jurisdictions, retention periods, consent requirements, and AWS regions apply?
- What benchmark dataset size, demographic coverage, hardware profile, and acceptance thresholds will be approved?
- Who owns the benchmark, provider recommendation, and final production approval?
