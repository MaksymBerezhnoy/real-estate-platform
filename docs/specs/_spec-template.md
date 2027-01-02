# SPEC_ID Title

Guide for SPEC_ID:
- 0001-0099 - Platform: project-wide contracts and large-scale features
- 0100-0199 - Modules of the plugin (services, REST, CLI, admin)
- 0200-0299 - Compatibility
- 1000-1999 - Blocks, editor panels and other separate UI elements
- 2000-.... - Refactoring and new isolated features

**Naming like 0007, 0007a, 0007b allowed for specs which are different variations of some base
functionality.**

## Status

- State: Implemented | Partially implemented | Planned
- Last updated: YYYY-MM-DD
- Verified against: `main` at COMMIT (for a spec written from existing code)
- Sources: PR numbers, plan sections, prototype screens
- Related:
  - (other specs)

---

## Summary

1-3 paragraphs describing what this spec covers and where it fits in the system.

---

## Goals

- ...
- ...

## Non-goals

- ...
- ...

---

## User-facing behavior (if presented)

Describe the end-to-end behavior from the user's perspective.

- What users can do
- What happens on save
- What happens on render
- What happens on failure

---

## Data model (if presented)

- Data structures (JSON/TS types)
- Storage location(s)
- Derived vs persisted fields
- Backward compatibility / migration notes

---

## Server-side contract (if presented)

- Entry points (hooks/filters, REST endpoints)
- Permissions model
- Sanitization model
- Rendering behavior
- Error handling

---

## Admin area/Editor contract (if presented)

- UI surfaces and responsibilities
- State model
- Actions (create/update/delete/move)
- Serialization for save
- Validation rules and UX constraints

---

## Frontend/runtime contract (if presented)

- Enqueued assets (scripts/styles)
- Initialization rules (idempotency, DOM ready, observers)
- Accessibility requirements (ARIA, keyboard handling)
- Progressive enhancement / no-JS fallback

---

## Extensibility (if needed)

- Stable hooks/filters
- JS globals exposed
- Customization points (what is intended to be overridden)

---

## Performance considerations (if needed)

- Hot paths
- Caching strategy
- Expected budgets (optional)

---

## Security considerations (if needed)

- Trust boundaries
- Sanitization/escaping
- Capability checks

---

## Known limits and open decisions (if needed)

- Accepted limits: behavior that is known to be imperfect and was left as it is, with the reason
- Gaps: where the code differs from the plan or the prototype
- Open decisions: questions that wait for the owner

---

## Acceptance criteria

A checklist of testable statements.

- `[x]` - holds on `main` and an automated test covers it (name the test file)
- `[ ]` - not covered by an automated test, or not implemented yet (say which)

- [ ] ...
- [ ] ...
