# PHVR physical-device QA execution plan

**Execution status: NOT RUN on hardware in PHVR-W0-001.** Automated WebXR tests/build are separate evidence. This plan is executable by a QA operator with the devices below. No checklist item is pre-marked PASS.

## Controlled test setup

Use a dedicated testing deployment on an isolated lab network, synthetic users/content/attempts and a proven disposable testing database. Never reuse PharmVR production/staging credentials. Pin Laravel/WebXR/Flutter SHAs in the run record, use the exact built assets from that source, and verify the API destination before login. For Android/Quest use a secure HTTPS context trusted by the device; do not disable browser security to make immersive WebXR start. Provisioning that lab endpoint is a separate authorized action; this task did not deploy it.

Create synthetic users A/B, one pretest-incomplete user and one legally completed pretest with `passed=false`. Prepare active session, interrupted session and finalized session fixtures through the controlled test API. Record IDs only; remove bearer/handoff/device tokens and personal data from HAR, screenshots and console exports. Record OS/browser/device/controller firmware, display refresh rate, input mode, build SHA, date/operator, network type and available audio route. Backend logs should use correlation IDs with redacted tokens.

## Device matrix

| ID | Hardware/mode | Required execution | Current status |
|---|---|---|---|
| D1 | Desktop Chrome, keyboard/mouse | Run all applicable cases independently | NOT RUN |
| D2 | Desktop Edge, keyboard/mouse | Repeat D1; independent browser/profile | NOT RUN |
| A1 | Physical Android phone, touch | Portrait/landscape, actual Flutter→browser handoff, suspend/resume | NOT RUN |
| Q1 | Meta Quest Browser, immersive + controllers | Right/left selection, joystick/teleport, enter/exit immersive, recenter | NOT RUN |
| Q2 | Meta Quest hand tracking | Capability discovery first; selection and parity only when actually available | NOT RUN / SUPPORT UNVERIFIED |
| C1 | Cardboard phone, Tier-2 limited mode | Gaze/touch navigation, readable UI and honest limitations | NOT RUN |

Source advertises optional `hand-tracking` and renders `<Hands />` in `PharmVRXRCanvas.tsx`; that alone does not demonstrate scene-wide hand selection support. If unavailable, record NOT_SUPPORTED with observed capability and controller fallback. Advanced component Focus/Inspection is a future blueprint feature: test current hotspot/panel focus only; record advanced focus as NOT_IMPLEMENTED, not a test pass.

## Cases and expected evidence

Every case records: device ID, run ID, starting state, exact actions, expected/actual result, PASS/FAIL/BLOCKED/NOT_SUPPORTED, screenshot/video or trace filename, correlated backend session ID and defect ID. A failure prevents completion of the affected hardware gate.

| Case | Operator action | Expected behavior / evidence to record |
|---|---|---|
| QA-01 Login and handoff | Log in synthetic A in Flutter or WebXR; launch the selected module. Capture a redacted network trace. Repeat expired and already-used handoff. | Correct account/module, no raw token left in URL after exchange; invalid handoff rejected; no unrelated session created. Record redirect/HTTP sequence. |
| QA-02 Eligibility | Launch as pretest-incomplete user, then completed-pretest `passed=false` user. | First denied; second follows backend readiness without mandatory retake; correct assessment score still displayed. |
| QA-03 Start retry | Double-activate start, refresh and reopen current scene before evidence. | Same active session ID, started_at and rule hash; no duplicate official session. |
| QA-04 Movement | Desktop WASD/look; phone drag/joystick; Quest thumbstick and teleport where present. Traverse doors and corridor. | Predictable orientation, no unintended input while UI is active; no stuck camera. Record drift/clipping/teleport defects, not invented physical distance criteria. |
| QA-05 Ordered path | Visit corridor checkpoints out of order, repeat one, then complete correct order. | No premature `follow_personnel_path`; correct ordered completion accepted once. Video plus backend accepted slug list. |
| QA-06 Interaction/current focus | Select a hotspot/panel, leave its hit area, cancel and select a nearby object; use both controller hands where supported. | Correct target, readable feedback, disabled actions stay disabled; no evidence from opening a generic panel. Advanced focus mode stays NOT_IMPLEMENTED. |
| QA-07 Machines | For all 13 canonical scenes follow the documented existing learner actions; especially material verification/load/lubricant/run/record, coating prep/load/run/QC, leak check/BMR and cartoning setup. | Each intended action emits its exact dedicated slug only after the action, and backend acknowledges once. Preserve overlay audio/HMI. Do not invent process limits or label fixture QC as real-world measurement. |
| QA-08 Duplicate action | Repeat a completed inspection/run/record trigger or double-tap it. | No duplicate accepted row/event; UI reconciles backend state. Generic telemetry may repeat without becoming required evidence. |
| QA-09 Pause/exit | Release pointer lock/press Escape on desktop; background app; exit immersive on Quest; return to scene. | No accidental completion or extra machine action. Record actual pause behavior; if no explicit pause facility exists, record limitation and verify session remains truthful. |
| QA-10 Resume | After at least two accepted actions, refresh/reopen; on phone suspend and return; on Quest remove/re-wear headset. | Same eligible current session and accepted evidence; no loss/double counting; scene handles stale local state. |
| QA-11 Disconnect/reconnect | Disconnect Wi-Fi during action, during finish, and after acknowledged step; reconnect and retry. | No client-only official completion; server current/resume resolves uncertain result; single official outcome. Record queued/dropped requests and visible recovery message. |
| QA-12 Finish/final immutability | Attempt finish with missing evidence, then complete requirements and finish. Reopen final session and attempt further action. | Incomplete denied; valid finish backend-verified; finalized facts not changed by retry/action; official VR score remains unavailable rather than fabricated. |
| QA-13 Account isolation | Log out A, sign in B, inspect current state; retry A's session request only in controlled QA with synthetic IDs. | No A data or writable session exposed to B; logout/token lifecycle findings logged for review. |
| QA-14 Touch/controller parity | Repeat representative verify/load/run/record/QC actions using D1/A1/Q1, plus Q2 only when available. | Same semantic slug and server facts, without demanding identical gestures. Record any inaccessible control as defect. |
| QA-15 Orientation/recenter | Phone rotate portrait↔landscape mid-panel and mid-machine; Quest recenter and change floor/local space if offered. | Panels remain usable, camera/hand alignment coherent, no unintended evidence or session restart. |
| QA-16 Audio | Start/stop/reset mixer and coater, mute/unmute OS/browser, background/resume; switch headset/audio output. | Sound follows actual machine state, no duplicated/unstoppable loops, no surprise burst on resume. Record spatial positioning as unverified if only non-spatial audio is implemented. |
| QA-17 UI readability | Read objectives, instructions, BMR/QC and results; use smallest supported phone and comfortable Quest view. | No clipped actionable text or unreachable buttons; record text size/distance/glare issues with screenshots. No unsupported claim of accessibility compliance. |
| QA-18 Comfort | Operator performs movement/turning/machine sequence, then records discomfort and stops if uncomfortable. | Record qualitative comfort, repro steps and selected locomotion; never require continued use after discomfort. |
| QA-19 Performance | Capture idle, traversal, and active machine phases on each device as below. | Actual trace/video and metrics available; no PASS based solely on successful Vite build. |

## Performance capture procedure

Use browser Performance recording on desktop, remote debugging for physical Android/Quest when available, and device/system frame tooling supported in the lab. Record tool/version and whether it measures browser frame timing, XR compositor frame timing or only a visual estimate. Capture an approximately 60-second sample after warm-up for (a) lobby idle, (b) corridor traversal, (c) Tablet Press running, (d) final mixer, (e) coater and (f) packing; repeat a scene-entry/exit loop to inspect memory/resource growth. These durations are QA sampling protocol, not CPOB/research process values.

Export raw trace plus median/p95 frame duration where measurable, dropped frames/stalls, device refresh rate, JS/GPU timing where available, memory, thermal/battery state and audio issues. Record network latency separately. If tooling cannot expose a metric, mark NOT_MEASURED. Establish PM-approved device performance budgets from measured baseline before assigning performance PASS; do not fabricate an FPS threshold in the content or scoring rules.

## Completion and handoff

The hardware gate closes per device only after applicable cases have results, failures are resolved or explicitly accepted, redacted evidence is archived, and QA/PM signs the run. Hand tracking/Cardboard limitations must remain visible. Source test PASS does not close D1/D2/A1/Q1/Q2/C1. Future runtime work should reuse this matrix and compare per-device semantics and recorded performance to this baseline.
