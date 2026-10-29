# PharmVR Studio · Information architecture v1

| Group | Destination | Current backing | Status |
| --- | --- | --- | --- |
| Overview | Dashboard | Laravel counts, sessions, attempts | Live |
| Learning | Curriculum / OBE | No approved authoring contract | PLANNED |
| Learning | Modules | Education routes | Live |
| Learning | Learning Journey | LD-001 draft only; no runtime authoring | PLANNED |
| Learning | Materials | Videos and documents | Live |
| Learning | Assessments | Assessment/question routes | Live |
| Simulation | Scenes | VR scene content and layouts | Live, subject to existing permissions |
| Simulation | Equipment | VR devices route | Live under monitoring permission |
| Simulation | Scenario, Versions | No unified authoring UI | PLANNED |
| Students | Students | Users filtered to student role | Live |
| Students | Sessions, Progress | Monitoring routes | Live |
| Students | Attempts | Student detail/report and assessment report | Read-only |
| Analytics | Learning / VR | Advanced reports hub | Existing; review each chart's contract |
| Analytics | Assessment | Assessment reporting | Existing |
| Knowledge | Documents | Document routes | Live |
| Knowledge | Knowledge Base, VIRA | AI source/dashboard routes | Existing |
| System | Users / Roles, Settings | Users and settings routes | Live under existing gates |

Navigation labels are descriptive; they do not grant permissions. Existing `@can` checks and route middleware remain authoritative. No unavailable module links to an invented endpoint. Tables added in this task use server search/filter/sort where supported, pagination, responsive overflow and explicit empty states. Bulk actions are not shown.

Owner review order: login → dashboard → users/students → student detail/progress → VR sessions → assessments → analytics → documents → settings. Functional page polish is incomplete beyond the task's changed views; see QA.
