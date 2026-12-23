# Restricted-file test

Checks that closed descriptions do not hand out their files, text, file names or record on any route.
Run it on a throwaway test system only: the fixture builder writes straight into the database.

1. As root: `php fixtures.php --i-am-a-throwaway-system <atom root> <database> <sample.jpg>`, then rebuild the search index.
2. Write `users.json` (mode 600, never committed): test accounts for researcher, editor and admin, plus API keys.
3. `python3 run.py http://127.0.0.1 fixtures.json users.json --out results.json` (run it on the host itself: the image server check answers only to localhost). Allow about 40 minutes, or start one run per role at the same time with `--role anon`, `researcher`, `editor` and `admin`.

Cases: published control, draft, each embargo type, expired and future embargo, classified, donor closure, ICIP, ODRL, and children of the inheriting ones.
Exit 1 means a leak, or a published control that stopped working. OBSERVE marks a case with no written rule.
Not covered: image tiles through a running Cantaloupe (only its access decision is tested), portable and batch exports, GraphQL, OAI-PMH, and records whose layout is not the library one.
