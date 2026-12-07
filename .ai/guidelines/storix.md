# Pixera project instructions

Use Pixera as the official name. This guideline's legacy filename is retained deliberately; see [the rename record](docs/development/project-renaming.md). Do not rename infrastructure or safety identifiers during branding work.

Read and follow [the shared AI development workflow](docs/development/ai-agent-workflow.md) before every task. Paths here are relative to the repository root. This maintained Boost generation input references the shared project rules rather than duplicating them.

Follow the five [accepted ADRs](docs/architecture/decisions/README.md), [source study](docs/requirements/urs-analysis.md), [controlled addendum](docs/requirements/urs-addendum-v1.0.md), [decision register](docs/requirements/decision-register.md) and [provisional Phase 0.5 standards](docs/development/coding-standards.md). Phase 0.4 reconciliation is complete, pending joint approval; Richa selected 11 directions and ten decisions remain deferred. Do not invent requirements, populate the empty URS placeholder, silently override ADR-004 for registered clients or approve unresolved details. Provisional documentation does not authorize Phase 0.8 or Phase 1.

Verify actual runtime and package versions rather than treating generated summaries as deployment policy. Do not reinstall Boost or install dependencies, skills, or MCP servers without approval. Preserve useful integrations and installed skills.

Follow the owner-approved [Pixera global design standard](docs/development/frontend-standards.md#pixera-global-design-standard): black, white and neutral grey, centralized theme tokens and reusable components across all existing and future frontend modules. Decorative colored accents require explicit owner approval.

Apply the owner-approved [full-stack delivery, design, maintainability and performance rules](docs/development/frontend-standards.md#owner-approved-delivery-and-performance-standards): actual API-backed frontend/backend delivery together; design references or explicit design approval; shared monochrome components/tokens; focused readable functions; no oversized pages/controllers, duplicated work or fabricated facts; measured performance and joint backend/frontend verification. Preserve approved existing screens and fresh tenant authorization. This maintained generation input references the single detailed standard rather than duplicating it.

For Settings, follow [the shared source/activation record](docs/development/settings-module.md): tenant-scoped configuration, personal preference separation, captured agency/revision checks, permission-aware presentation, lazy active-tab loading and honest unavailable states. Wait for owner design references before visual implementation; preserve approved screens.

For every user-facing task, apply the [permanent Vue UI system](docs/development/frontend-standards.md#permanent-vue-ui-system) and consult [the actual component APIs and route coverage inventory](docs/development/ui-design-system.md). Use canonical primitives and centralized tokens, preserve approved layouts, keep every page responsive, and verify mounted pages in the actual browser before claiming visual acceptance. Update the inventory when shared component contracts or route coverage change.
