# TraceXact

A web shop for a made-up laser engraving studio. You buy ready-made pieces or send your own design for a quote. Every order shows where it is until it reaches you.

This is version 0.1. Only the API exists so far. It has accounts, three roles and rate limits. The shop's pages come in version 0.2.

## Run it

You need Docker Desktop and Git.

```powershell
git clone https://github.com/An3DCu/TraceXact.git
cd TraceXact
Copy-Item .env.example .env
```

Fill in the three empty values in `.env`. Its comments give a command that makes `TOKEN_SECRET`. On macOS or Linux, use `cp .env.example .env` in place of `Copy-Item`. On Linux, also set API_UID in .env to the number `id -u` prints.

```powershell
docker compose up -d --wait
```

The first start installs the PHP packages. That can take a few minutes. Until it ends, the API's routes answer 502. Then http://localhost:8080/api/health says UP.

## Make the first admin

```powershell
docker compose exec api php bin/make-admin.php
```

## Test it

```powershell
docker compose run --rm api composer check
```

## API

The routes are described in [docs/openapi.yaml](docs/openapi.yaml).

## License

The code is under the MIT license. See [LICENSE](LICENSE).
