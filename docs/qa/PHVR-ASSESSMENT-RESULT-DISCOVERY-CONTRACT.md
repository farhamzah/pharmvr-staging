# Learner assessment result discovery

PHVR-QA-BE-005. Additive authenticated Intro contract; no new route or migration.

`GET /api/v1/assessments/{moduleSlug}/{type}` adds the always-present nullable field
`data.attempt_info.latest_completed_result`:

```json
{"attempt_id": 2, "status": "completed", "attempt_number": 1}
```

The numbers above are illustrative, not client defaults. Absent discovery is JSON
`null`, never 0, an assessment ID, a guessed ID or a fabricated object.

## Selection and availability

The current authenticated user and the exact active assessment resolved by Intro
scope the query. The attempt's captured module ID/type must match that assessment.
Only non-superseded final statuses `completed` and `failed` are candidates. A score
in [0,100], non-null passed flag, valid chronological start/completion timestamps,
and the existing `captured_complete` immutable snapshot integrity are required.
Legacy/unverified, incomplete/corrupt and nonfinal records are not advertised.
Missing answers are not automatically corruption: existing submission semantics
allow unanswered questions. Discovery never recomputes scoring or passage.

Order eligible candidates by `completed_at DESC`, then `id DESC`. Skip unreadable
candidates and continue to the next readable final result. No score-based ranking.
Equal completion timestamps select the higher attempt ID. Candidates are loaded in
batches; there is no fixed history cutoff that could conceal an older valid result.

`attempt_id` is the selected owned attempt's positive integer primary key.
`status` is its saved `completed` or `failed` string. `attempt_number` is the count
of this user's attempts for this assessment with ID <= the selected ID, exactly as
in AttemptResource, including earlier active, superseded or legacy attempts. It is
a read-time ordinal over retained rows, not an immutable sequence column.

A newer failed attempt is selected over an older passing attempt. A newer active
attempt is excluded while the older completed result remains discoverable.
Historical `has_passed`/`highest_score` and current `status`/`latest_score` remain
separate existing facts; this additive field does not alter their calculations,
eligibility, readiness, recommended action or `can_start`.

## Authorization and compatibility

The reference is only a discovery hint. To open it, GET
`/api/v1/assessment-attempts/{attempt_id}/result` with the current authenticated
session. That endpoint independently scopes ID plus authenticated user and checks
snapshot integrity. Unknown/foreign IDs return 404; unauthenticated reads return
401; a captured incomplete snapshot returns 409. A reference can become stale;
handle read-time rejection without guessing another ID or invoking POST /start.

The baseline known-ID result endpoint also permits owned in-progress/legacy
metadata (with unavailable fields). That backward-compatible behavior is unchanged;
those records are not offered as completed result references. Malformed known-ID
date reads retain their existing error behavior. Discovery does not turn a reference
into a bypass or claim all owned known-ID reads are final results.

Only attempt ID, saved status and ordinal are returned. No user ID, answers, answer
keys, question content, snapshot body or submission fingerprint is added to Intro.
Snapshots/answers may be read server-side solely to apply the existing integrity
check. Discovery and result reads perform no start, submit, repair or evidence write.

Old clients may ignore this optional object. Clients must bind it to the current
account and Intro assessment/module/type context and fetch a fresh authorized
result. Null means no eligible discoverable final result, not no historical attempt
and not failure to pass. Existing BE-002 counts and BE-004 durations remain intact.
