# PRD Deviations

This note records implementation constraints and deliberate trade-offs.

- `quiz_runs_exactly_one_owner` is a PostgreSQL-only database check. SQLite does not enforce that cross-column check; `QuizRun` and `RunService` now reject missing or conflicting owners before creating runs.
- The user avatar column remains limited to 255 characters. Google avatar URLs over that limit are stored as `null`, rather than truncated, so sign-in succeeds without a broken URL; affected users may not see an avatar.
- The local Compose stack continues to serve built frontend assets by default. An optional Vite development workflow is documented separately and does not change production configuration.
- SQLite regression tests and an isolated PostgreSQL parity test were run for the query changes. No live production environment was modified or verified.
