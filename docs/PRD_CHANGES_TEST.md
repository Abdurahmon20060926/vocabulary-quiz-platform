# PRD Changes and Test Checklist

## Automated verification

- SQLite feature suite: 59 tests passed, 454 assertions.
- Frontend type-check: `npm run typecheck` passed.
- Frontend production build: `npm run build` passed.
- Suggestion parity: one SQL query matched the PHP reference on SQLite and PostgreSQL; PostgreSQL used an isolated temporary database.
- Optional Vite profile: client endpoint returned HTTP 200; default Compose service list remains `db`, `app`, and `webserver`.
- `public/hot` is ignored by Git and excluded from Docker build contexts.

## Manual checklist

- [ ] Start the default Compose stack and confirm the app remains available at `http://localhost:8080`.
- [ ] Start `docker compose --profile vite up vite`; confirm Vite hot reload works on port 5173.
- [ ] Stop Vite with Ctrl+C and confirm `public/hot` is removed.
- [ ] Play a strict quiz and choose a wrong answer; confirm the selected option is highlighted red.
- [ ] Check guest cookies over HTTP and HTTPS, including HTTPS behind the configured proxy.
- [ ] Verify guest and authenticated runs are still attributed to exactly one owner.

The manual checks above were not performed in a real browser or against a live OAuth provider.
