# Company pack guide

A **company pack** is a folder that makes the platform yours: name, logo, colours for the light
and dark theme, departments and people. The engine in this repository stays generic; everything
company-specific lives in the pack.

```
packs/my-company/
├── pack.yaml          required: company, languages, branding
├── departments.yaml   optional: teams
├── people.csv         optional: roster
├── processes/         optional: request processes (one YAML each)
└── branding/
    ├── logo.svg       optional
    └── favicon.ico    optional
```

Start from `packs/_skeleton` (minimal) or `packs/demo` (a complete fictional example).

```bash
php artisan pack:install packs/my-company --validate-only   # lists every problem, changes nothing
php artisan pack:install packs/my-company                   # installs or updates
```

You can also zip the folder and upload it on the first-run setup screen or in
**Admin → Settings → Company pack**. Installing again **updates** what is there (matched by
department key and person email); projects and tasks are never touched.

> Keep real packs private. `packs/*` is git-ignored in this repository, apart from `_skeleton` and `demo`.

## Translatable text

Any text shown to people can be a plain string (in `default_locale`) or a map per language:

```yaml
name: { el: "Ποιότητα", en: "Quality" }
```

## pack.yaml

| Key | Required | Meaning |
| --- | --- | --- |
| `format` | | Always `1` for now. |
| `slug` | ✓ | Short id: lowercase letters, digits, `-`, `_`. |
| `version` | | Your own version label, shown in Admin → Settings. |
| `company.name` | ✓ | Short name (header, emails, page titles). |
| `company.legal_name` | | Footer and PDFs. |
| `company.frameworks` | | Optional reference line in the footer, e.g. "Audit trail per ISO/IEC 27001:2022". |
| `company.contact_email` | | Who people contact for help. |
| `locales` | ✓ | Interface languages offered, e.g. `[el, en]`. |
| `default_locale` | | Defaults to the first of `locales`. |
| `timezone` | | Defaults to `Europe/Athens`. Times are stored in UTC. |
| `branding.logo` | | Path inside the pack (SVG preferred, or PNG). Shown on the dark header band. |
| `branding.favicon` | | ICO, PNG or SVG. Defaults to the logo. |
| `branding.font` | | `commissioner` (default, includes Greek) or `manrope` (Latin only; Greek falls back to Commissioner). |
| `branding.colors.light.*` / `branding.colors.dark.*` | | See below. |
| `projects.default_visibility` | | `members` (default) or `public` for new projects. |

### Colours

Each theme takes any of these keys (6-digit hex). Anything left out keeps the built-in palette
(apricot accent on a deep fig header).

| Key | Used for |
| --- | --- |
| `primary` | Accent: main buttons, active tab underline, today marker. |
| `primary_dark` | Hover / pressed accent. |
| `on_primary` | Text on top of the accent. Check the contrast. |
| `header` | The top band and dark buttons. |
| `canvas` | Page background. |
| `surface` | Cards and panels. |

```yaml
branding:
  colors:
    light: { primary: "#0F766E", primary_dark: "#115E59", on_primary: "#FFFFFF", header: "#0B1F3A" }
    dark:  { primary: "#2DD4BF", primary_dark: "#5EEAD4", on_primary: "#042F2E", header: "#0F2A4D" }
```

A flat list (`colors: { primary: … }`) is read as the light theme.

## departments.yaml

A list of teams. A department can join a project as a whole: every member then sees the project
and can work on its tasks.

| Key | Required | Meaning |
| --- | --- | --- |
| `key` | ✓ | Short Latin id (`rnd`, `quality`). Used in `people.csv`; never change it once in use. |
| `name` | ✓ | Display name (translatable). |
| `color` | | Badge colour. |
| `notify_email` | | A team mailbox (e.g. a Microsoft 365 group). Notifications about tasks for the whole department go there instead of to each member. |

## people.csv

```csv
name,email,role,departments,job_title,password
Jane Doe,jane.doe@example.com,admin,it*;quality,IT Manager,
```

| Column | Meaning |
| --- | --- |
| `name` | Full name. |
| `email` | Work email. People sign in with Microsoft 365 using this address. |
| `role` | `member` (default), `manager`, `auditor` or `admin`. |
| `departments` | Department keys separated by `;`. A trailing `*` marks the department lead. |
| `job_title` | Optional. |
| `password` | Optional, only for local sign-in (`ENABLE_LOCAL_AUTH=true`), e.g. for a first admin. Never put real passwords in a shared pack. Set only when the person has none yet. |

Re-installing adds departments to people but never removes any; manage removals in **Admin → Users**.

## Processes (processes/*.yaml)

A **process** turns a request form into a project with a team. Typical flow: anyone submits the
form → the process **coordinators** are notified → they form the team (departments get their
default tasks) → the request moves through **stages** → a **decision** is recorded → the request is
closed into the **design record** (or rejected). The requester is kept informed and can be asked
for missing information inside the app.

Each department of the team sees **only its own tasks and the fields marked for it**; coordinators,
admins and auditors see everything. This is enforced on the server (pages, files, exports, PDF).

**YAML or the builder.** Admins can also build and change processes in the app, under
**Admin → Processes** (new process, or *Builder* on an existing one), without writing YAML. Both
produce the same definition and are checked by the same rules. The builder works on a draft that is
saved as you type; *Publish* makes it a new version. Installing the pack again publishes a new
version only if the YAML itself changed, and never touches a draft. Requests already running always
keep the version they started with. *Download YAML* on the process page exports what the builder
made, so you can keep it in your private pack.

```yaml
key: npd                         # short id (lowercase, digits, - or _), stable forever
name: { el: "Αιτήματα νέων προϊόντων", en: "New product requests" }
description: { el: "…", en: "…" }   # optional, shown on the Requests page
numbering: "NPD-{YYYY}-{###}"    # {YYYY} or {YY} year, {###} sequence per year (any number of #)
title_field: product             # the field that becomes the request title
color: "#F08A24"
due_days: 7                      # due date of default tasks, in days after the team is formed
attachments: true                # allow files with the request
coordinators: [jane@company.com] # optional; only used while none are set (Admin → Processes)

departments:                     # department keys (departments.yaml) that can join a request
  - key: rnd
    default: true                # pre-ticked when forming the team
    tasks:                       # created once per request when the department joins
      - { el: "Αξιολόγηση αιτήματος", en: "Assess the request" }

stages:                          # at least two; requests start at the first
  - key: s01
    name: { el: "Αίτημα πωλήσεων", en: "Sales request" }
    ref: "Ε19-3 Ιδέα / πρόταση"  # optional reference, e.g. to a quality procedure
    owners: [sales]              # optional, informative

decisions: [accepted, accepted_with_changes, rejected]   # or { key, label, rejects: true }

record:                          # the design record PDF
  title: { el: "Αρχείο σχεδιασμού", en: "Design record" }
  signatures: [{ el: "Υπεύθυνος ομάδας σχεδιασμού", en: "Design team lead" }]

steps:                           # the form, one screen per step
  - name: { el: "Βασικά", en: "Basics" }
    fields:
      - key: product             # lowercase, digits, _
        type: text               # text | textarea | number | date | choice | multi
        label: { el: "Προϊόν", en: "Product" }
        hint: { el: "π.χ. …" }   # optional
        required: true
        half: true               # half width on wide screens
        options: [A, B]          # choice / multi only; or { value, label }
        when: { field: kind, in: [Υπάρχον] }   # or not: [Νέο]; refers to an earlier field
        departments: all         # who sees it: all | [rnd, quality] | [] (coordinator only)
```

Rules worth knowing:

- Installing the pack again publishes a **new version** only when the definition changed. Requests
  keep the version they started with, so a running request is never broken by an edit.
- **Admin → Processes** sets coordinators, edits default tasks (one per line, `Ελληνικά | English`),
  turns a process off, and downloads or uploads the YAML (each upload is a new version).
- The requester always sees their own answers; a department sees a field when it is in the team and
  listed in `departments` (or the field says `all`).
- Every step (submission, team, stage, decision, question, answer, closing) is in the request
  history and in the audit log.

### Flow: skipped stages, routes, gates, parallel stages

By default stages run one after another. Optional keys on a stage turn the list into a flow. In
the builder, the *Stages* tab is a diagram: drag the boxes, drag from a stage's ● onto another
stage (or *End* / *Rejection*) to add an arrow, click a box or an arrow for its settings.

```yaml
stages:
  - key: review
    name: { el: "Αξιολόγηση", en: "Review" }
    next: [costing, packaging]          # two or more = parallel stages (default: the next in the list)
  - key: costing
    name: { el: "Κοστολόγηση", en: "Costing" }
    next: [decision]
    requires: { tasks_done: [procurement] }   # gate: the department's tasks must be done
  - key: packaging
    name: { el: "Συσκευασία", en: "Packaging" }
    when: { field: kind, in: [Νέο] }    # otherwise "Not required" and the flow moves on
  - key: decision
    name: { el: "Απόφαση", en: "Decision" }
    join: true                          # waits for every parallel branch that leads here
    requires: { decision: true }        # gate: a decision must be recorded
    routes: { accepted: sample, accepted_with_changes: costing, rejected: close }
layout: { review: [40, 80] }            # box positions in the diagram (written by the builder)
```

- `next` and `routes` point at stage keys, `end` (the request is ready to close) or `close`
  (rejection). Loops back are allowed.
- `when` uses a choice or multi field of the form, like the conditions on fields. The first stage
  cannot have one.
- A gate blocks *Complete stage* until it is met. The coordinator can go ahead anyway with a
  reason, which is kept in the history, the audit log and the design record.
- The coordinator completes each open stage; the request goes where the decision and the arrows
  say. *Jump to a stage* (under *More actions*) closes every open stage and opens the chosen one.
- The members of a stage's owner departments who are in the team are notified when it opens.
- The checks refuse a stage that can never be reached, a stage that never leads to the end, and
  arrows to unknown stages or decisions.
- A process without these keys behaves exactly as before.
