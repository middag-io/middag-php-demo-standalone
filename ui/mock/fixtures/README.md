# Dev fixtures — captured page contracts

These `*.json` files are the **exact Inertia page objects** the PHP backend
emits for each route (`component` + SharedProps + `props.contract`). The
standalone dev app (`npm run dev`, via `src/app.tsx`) replays them so you can
build and preview the UI with **no PHP backend running** — and what you see is
what production renders, because it is the production contract.

One file per route:

| Fixture | Route | Shell / layout |
|---|---|---|
| `login.json` | `/login` | auth / stack — chromeless `form_panel` |
| `dashboard.json` | `/` | basic / dashboard — metrics + chart |
| `tickets.json` | `/tickets` | basic / dashboard — metrics + cell showcase |
| `ticket-detail.json` | `/tickets/1` | basic / sidebar — status lifecycle + tabs |
| `ticket-new.json` | `/tickets/new` | basic / wizard — `form_panel` |
| `agents.json` | `/agents` | basic / dashboard — CrudBuilder supervisor roster (full width) |
| `agent-detail.json` | `/agents/1` | basic / dashboard — metrics + detail + mailto/sparkline table |
| `customers.json` | `/customers` | basic / stack — card grid |
| `parity.json` | `/parity` | basic / stack — dual-ORM |
| `help.json` | `/help` | immersive / stack |
| `coverage.json` | `/coverage` | immersive / stack |

`csrfToken` is scrubbed to `"dev-csrf-token"` — the mock router never POSTs for
real, so a live token would be both useless and noise in the repo.

## Refreshing after a backend change

When a controller changes the contract it emits, re-capture from the live server:

```bash
# from the repo root, on a throwaway SQLite file
export DATABASE_URL="pdo-sqlite:////tmp/fixtures.sqlite" APP_ENV=dev APP_DEBUG=1
php shells/standalone/bin/console install:db && php shells/standalone/bin/console seed:demo
php -S localhost:8090 -t shells/standalone/public shells/standalone/public/index.php &

# log in: read the CSRF token from /login, then POST it
CSRF=$(curl -s -c /tmp/c.txt http://localhost:8090/login \
  | grep -oE '"csrfToken":"[^"]+"' | head -1 | cut -d'"' -f4)
curl -s -b /tmp/c.txt -c /tmp/c.txt -o /dev/null -H "X-CSRF-Token: $CSRF" \
  -d "_token=$CSRF" -d "email=demo@middag.io" -d "password=middag" \
  http://localhost:8090/login

# capture each route's page object from the bootstrap <script type="application/json">,
# scrub the token, pretty-print into this dir. Example for one route:
route=/ ; name=dashboard
curl -s -b /tmp/c.txt "http://localhost:8090${route}" \
  | php -r '$h=file_get_contents("php://stdin");
      preg_match("/<script[^>]*application\/json[^>]*>(.*?)<\/script>/s",$h,$m);
      $p=json_decode(str_replace("<\\/","</",$m[1]),true); $p["props"]["csrfToken"]="dev-csrf-token";
      echo json_encode($p, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";' \
  > "ui/mock/fixtures/${name}.json"
```

Routes captured: `/login` (logged out), then authed `/`, `/tickets`, `/tickets/1`,
`/tickets/new`, `/agents`, `/agents/1`, `/customers`, `/parity`, `/help`, `/coverage`.
