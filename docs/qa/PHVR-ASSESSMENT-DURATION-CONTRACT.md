# Assessment result duration contract

PHVR-QA-BE-004. Applies to AttemptResource in submit and saved-result responses.

- `summary.time_taken_seconds` is elapsed whole seconds from `started_at` to
  `completed_at` for a final (`completed` or `failed`) attempt with chronological
  timestamps. It is a non-negative JSON integer. Equal timestamps return 0.
- Fractional seconds are truncated only after validating timestamp order.
- Missing timestamps, a completion before start, or an unfinished attempt return
  `null`: elapsed completion duration is unavailable. Zero is not a fallback.
- Malformed non-null timestamp values retain the existing Eloquent date-cast and
  API exception behavior (HTTP 500); they are not coerced, repaired or hidden.
- Existing response keys/envelopes, integrity availability/provenance, scoring,
  thresholds, snapshots, authentication/ownership and evidence behavior remain.
  Reading a result never rewrites its persisted timestamps or other saved rows.
- Both verified and legacy summary branches use the same duration calculation.
  Snapshot-integrity rejection remains HTTP 409; unauthenticated/foreign reads
  remain HTTP 401/404.

Previous source returned 0 for missing dates and reversed Carbon's signed
difference for chronological dates. No timestamp-specific invalid-data contract
was found in the baseline documentation. Null explicitly replaces the fabricated
zero while preserving the existing unavailable-value convention and response
structure. Clients must not treat unavailable duration as valid zero; completed
valid results continue to supply an integer. Flutter validation is unchanged.
