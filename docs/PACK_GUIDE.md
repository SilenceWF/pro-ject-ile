# Company pack guide

A **company pack** is a folder that makes the platform yours: name, logo, colours for the light
and dark theme, departments and people. The engine in this repository stays generic; everything
company-specific lives in the pack.

```
packs/my-company/
├── pack.yaml          required: company, languages, branding
├── departments.yaml   optional: teams
├── people.csv         optional: roster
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

## Processes (coming next)

The next version adds `processes/*.yaml`: multi-step request forms, stages, default tasks per
department and which department sees which field. This guide will describe the format then.
