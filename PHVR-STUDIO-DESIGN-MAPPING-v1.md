# PharmVR Studio · Design mapping v1

The semantic tokens live in `resources/css/app.css`. Proposed mapping for AGENT-A's future shared contract:

| Studio token | Value | Role |
| --- | --- | --- |
| `primary` | `#176b5b` | Main action, active navigation, links |
| `primary-dark` | `#105344` | Hover/focus emphasis |
| `background` | `#f5f7f5` | Application canvas |
| `surface` | `#ffffff` | Cards, sidebar, header |
| `surface-light` | `#edf3f0` | Quiet grouping and selected state |
| `divider` | `#d9e4de` | Subtle borders |
| `text-primary` | `#1b302b` | Main content |
| `text-secondary` | `#52635d` | Explanations |
| `text-tertiary` | `#667972` | Metadata |

Inter is the display and body typeface. Cards use a soft border and restrained shadow. The layout prioritizes 1440, 1280 and 1024 widths; sidebar reduces at 1024 and table containers scroll horizontally. The login page uses the same palette. Legacy Blade pages still have local dark-era utility patterns and page-level styles; the shared theme maps their semantic colors to the new palette, but full visual review of every page is still required.

Status semantics: neutral for unknown/no record, green only for a backend affirmative fact, and red only for a recorded error or failed result. “Planned” is a product availability label, not a validation result. A content draft must never be shown as approved.
