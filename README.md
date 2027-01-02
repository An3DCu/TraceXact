# TraceXact

A web shop for a made-up laser engraving studio. You buy ready-made pieces or send your own design for a quote. Every order shows where it is until it reaches you.

This is version 0.4 in progress. The API has accounts, three roles, rate limits, the shop's content, a cart for each account and checkout. The app shows the catalog, the portfolio, the team and the about page. People can register, sign in and see their account and their orders. People can also reset a lost password. A customer gets a mail when an order is paid and at each step after it. Staff can move a paid order to delivery. The admin can add and remove staff. Anyone can fill a cart. A test provider takes the payment. No money moves.

## Run it

You need Docker Desktop and Git.

```powershell
git clone https://github.com/An3DCu/TraceXact.git
cd TraceXact
Copy-Item .env.example .env
```

Fill in the four empty values in `.env`. Its comments give a command that makes `TOKEN_SECRET` and `MOCK_WEBHOOK_SECRET`. On macOS or Linux, use `cp .env.example .env` in place of `Copy-Item`. On Linux, also set API_UID in .env to the number `id -u` prints.

```powershell
docker compose up -d --wait
```

The first start installs the PHP packages. That can take a few minutes. The command waits for them. Then http://localhost:8080/api/health says UP.

The first start also builds the app. Then http://localhost:8080 shows it.

Every mail the shop sends lands in Mailpit at http://localhost:8025.

## Make the first admin

```powershell
docker compose exec api php bin/make-admin.php
```

## Work on the app

You need Node 26.13.1. Keep the stack running.

```powershell
cd web
npm ci
npm run dev
```

Vite serves the app at http://localhost:5173. It passes every `/api` request to the stack at 8080. After a change, `docker compose up -d --build web` puts the new build at 8080.

## Test it

Start from the repo's root.

```powershell
docker compose run --rm api composer check
```

The app has its own checks. They need `npm ci` first.

```powershell
cd web
npm run check
```

The browser tests take a guest's cart to a paid order and to a declined one. They run on a stack of their own at 8081. Stay in `web/` for them.

```powershell
npx playwright install chromium --only-shell
npm run e2e:up
npm run e2e
npm run e2e:down
```

## API

The routes are described in [docs/openapi.yaml](docs/openapi.yaml).

The payment providers are described in [api/src/Payments/README.md](api/src/Payments/README.md).

## License

The code is under the MIT license. See [LICENSE](LICENSE).
