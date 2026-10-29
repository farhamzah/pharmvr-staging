# PharmVR Studio · LD-001 mapping v1

Reference: WebXR `codex/phvr-ld-001-webxr` at `8977e73fc519203e56cd8d8bf147fdfa419be5f4`, especially `docs/learning/PHVR-LD-001_REPORT.md`, `PHVR-MASTER-LEARNING-STORYBOARD-v1.md`, `PHVR-13-SCENE-MATURITY-MATRIX-v1.md` and `PHVR-STORYBOARD-CONTRACT-v1.md`. No storyboard file was edited.

Conceptual canonical sequence: Hygiene → Gowning → Airlock → Production Corridor → Raw Material Warehouse → Weighing → Granulation → Final Mixing → Tabletting → Coating → Blistering → Secondary Packing → Finished Goods Warehouse (`warehouse`).

| Studio presentation | Authority and limit |
| --- | --- |
| Scene/module label in a session | Laravel session relations; missing link reads “Not recorded.” |
| Pretest / VR / posttest progress | Stored Laravel progress states displayed separately. A completed pretest may have stored `passed` or `failed`; its completion for readiness differs from a previous module's posttest PASSED requirement. |
| Session completion | `completion_verified_at` is a backend verification fact; session status and progress percentage remain telemetry. |
| Assessment result | Stored attempt `passed` and `score` only after completion; no client threshold. |
| Runtime version | Captured `runtime_version_id` relation when present; otherwise “Not captured.” |
| Accepted evidence summary | Backend verification is shown; the UI does not infer physical action or mastery from events. |
| Content validation | LD-001 is DRAFT_FOR_PM / CONTENT_VALIDATION_REQUIRED for all 13 scenes. No “approved” status is assigned by Studio. |

LD-001 describes 91 draft learning steps and 67 existing evidence references. Its registry is design-only and has no production API or approved authoring model. A read-only scene-order/content-status page would require an approved publication contract tying storyboard versions and validation decisions to Laravel scene/module identities. **ARCH_BLOCKED for editable journey/OBE and live validation status:** exact schema/API requirement is a versioned scene-learning-content resource with scene slug, ordered step IDs, content version, validation state, reviewer provenance, and publication state; this task does not create it. No frontend readiness or mastery evaluator is proposed.
