# Debugging production games

A read-only API returns the raw data behind a live game. It only runs selects, and never loads Verbs states.

Send the `DEBUG_API_SECRET` value from the server's environment in an `X-Debug-Api-Secret` header. While that variable is empty, every request gets a 401. It is separate from `STATS_API_SECRET`, so the companion app can't read game data.

`{game}` is a game's id or its four-digit join code.

| Endpoint | Returns | Options |
|---|---|---|
| `GET /api/debug/games` | Games, newest first | `status`, `limit` |
| `GET /api/debug/games/{game}` | Every row for the game: mode, template, admins, applications, users, players, teams, challenges, modifiers, configurations | |
| `GET /api/debug/games/{game}/events` | Verbs events that touched the game or anything in it, oldest first | `type`, `state_id`, `after`, `before`, `order=desc`, `limit` (200, at most 1000) |
| `GET /api/debug/games/{game}/snapshots` | The last saved Verbs state for the game and everything in it | `type` |
| `GET /api/debug/failed-jobs` | Failed queue jobs with their exceptions, newest first, for the whole app | `limit` |

- Ids too big for JSON numbers come back as strings.
- Passwords, emails, phone numbers, webhooks and tokens are replaced with `[hidden]`. Users only have their id, name and current game.
- A nuked game has no rows, but its events are still available by id.
- Exceptions from web requests aren't here. Those are in Nightwatch.
