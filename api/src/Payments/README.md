# Payments

The shop takes payments through a provider. `PAYMENT_PROVIDER` picks it.

`mock` is the default. It needs no account.

`stripe` runs Stripe Checkout in a sandbox. The Stripe CLI makes one with `stripe sandboxes create`. A sandbox runs out after some days. The CLI prints the date when it makes one.

To switch, fill in `STRIPE_SECRET_KEY` in `.env` and run this. It prints the signing secret.

```powershell
docker compose --profile stripe run --rm --no-deps stripe listen --print-secret
```

Put it in `STRIPE_WEBHOOK_SECRET`. Set `PAYMENT_PROVIDER=stripe` and run this.

```powershell
docker compose --profile stripe up -d
```

The stripe service sends the sandbox's events to the shop. Its log shows the signing secret too.

The Stripe provider is tested with built events only.
