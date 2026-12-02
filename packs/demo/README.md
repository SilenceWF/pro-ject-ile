# Helios Foods demo pack

The public demo company pack for pro-ject-ile. It contains a bilingual (Greek / English)
example: branding for both themes, seven departments and a small roster.

**Everything here is fictional.** "Helios Foods S.A." and every person in `people.csv` are
invented for demonstration only. Any resemblance to real companies or people is
coincidental. The `.example` email domain cannot receive mail.

## Install

```
php artisan pack:install packs/demo --validate-only   # check only
php artisan pack:install packs/demo                   # load it
php artisan demo:seed                                 # optional: sample projects and tasks
```

## Demo logins

All accounts use the password `password` (needs `ENABLE_LOCAL_AUTH=true`).

| Role            | Email                              |
|-----------------|------------------------------------|
| Admin           | admin@helios-foods.example         |
| Project manager | manager@helios-foods.example       |
| Member (Quality)| quality@helios-foods.example       |
| Member (Sales)  | sales@helios-foods.example         |
| Auditor         | auditor@helios-foods.example       |

Do not use these credentials outside a demo environment.
