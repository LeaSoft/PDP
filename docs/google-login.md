# Google sign-in

PDP lets people in with their work Google account. Only accounts managed by the
company Google Workspace get in: the server checks, on every sign-in, that Google
reports `email_verified = true`, that the Workspace domain (`hd`) is one of
`COMPANY_EMAIL_DOMAINS`, and that the email is on one of those domains. Personal
Gmail accounts, and personal Google accounts registered on a company address, are
rejected. The first sign-in creates an account with no roles; roles are still
granted in `/admin/users`.

An existing PDP account with the same email is linked on the first Google sign-in
and keeps all its PDPs, mentors, levels and notifications. At that moment its other
sessions and remember-me cookies stop working, and its email becomes read-only in
the profile.

Two-factor authentication in PDP is switched off: the second factor is Google's
2-Step Verification. Ask IT to enforce it in the Workspace admin console.

## 1. Create the OAuth client (Google Cloud Console)

1. Open https://console.cloud.google.com/ with a company account and pick (or create)
   a project for PDP.
2. **APIs & Services → OAuth consent screen**: user type **Internal**. Google itself
   then refuses accounts outside the organisation. App name `PDP`, support email, and
   the scopes `openid`, `email`, `profile`.
3. **APIs & Services → Credentials → Create credentials → OAuth client ID**:
   type **Web application**, with these **Authorized redirect URIs**:
   - `http://localhost:8080/auth/google/callback` (local Docker)
   - `https://pdp.leasoft.co/auth/google/callback` (production)
4. Copy the **Client ID** and **Client secret**. Keep the secret out of the repository,
   chats and GitHub Secrets: it only goes into `.env` files.

## 2. Local setup

In `.env`:

```dotenv
COMPANY_EMAIL_DOMAINS=leasoft.org
AUTH_PASSWORD_LOGIN=false
GOOGLE_CLIENT_ID=<client id>
GOOGLE_CLIENT_SECRET=<client secret>
GOOGLE_REDIRECT_URI=http://localhost:8080/auth/google/callback
```

Then run `docker compose exec php php artisan migrate` and open
http://localhost:8080/login. Google-only mode shows the corporate sign-in card
even with empty credentials. Its button is disabled until all three `GOOGLE_*`
values are set. After updating the running PHP configuration, the same button
opens Google using the existing frontend build.

## 3. Production rollout

The deploy workflow (`.github/workflows/deployment.yaml`) does not run migrations and
does not template `.env`. The server's `/pdp/PDP/.env` is mounted into the `php`
container, so the steps below are manual.

**Stage 1. Deploy with both ways in.** Nothing changes for people until the Google
keys are in `.env`.

1. Merge to `main`; the workflow deploys.
2. Right after the deploy, on the server:

   ```bash
   cd /pdp/PDP
   docker compose -f docker-compose.prod.yaml exec php php artisan migrate --force
   ```

   Without this migration `/admin/users` and Google sign-in fail on the missing
   `users.google_id` column.
3. Add to `/pdp/PDP/.env`:

   ```dotenv
   COMPANY_EMAIL_DOMAINS=leasoft.org
   AUTH_PASSWORD_LOGIN=true
   GOOGLE_CLIENT_ID=<client id>
   GOOGLE_CLIENT_SECRET=<client secret>
   GOOGLE_REDIRECT_URI=https://pdp.leasoft.co/auth/google/callback
   ```

   In the server shell, export the running release's `IMAGE_TAG` as described in
   [the runbook](runbook.md). Keep that tag for every container recreation below.
   Run `docker compose -f docker-compose.prod.yaml up -d --no-deps --force-recreate php`.

4. In the running PHP container verify the effective configuration without printing
   the OAuth secret:

   ```bash
   docker compose -f docker-compose.prod.yaml exec php php artisan tinker --execute='dump(\App\Support\AuthFeatures::passwordLogin(), \App\Support\AuthFeatures::googleLogin(), config("auth.company_email_domains"), config("services.google.redirect"));'
   ```

   Expect both flags to be true, the single domain `leasoft.org`, and the HTTPS
   production callback registered in Google Cloud. An Internal OAuth client may stop an external
   user on Google's own screen before PDP receives a callback.

**Stage 2. Everyone links Google.**

1. Review every page of `/admin/users`, including administrators. Compare each
   unlinked person's email with their real Google Workspace
   address. If someone has a personal address or an old alias, change it to their
   Google address (the person can do it in profile settings) **before** they sign in
   with Google. Otherwise Google creates a separate account. Resolve mismatches
   before cutover so the employee signs in to the account that owns their PDPs.
2. Once the addresses match, pilot "Continue with Google" with an employee and
   an administrator. Verify the employee can see their existing PDP and the
   administrator can still open `/admin/users`. Then have the remaining active
   users sign in once. The **Google** column shows ✓ for linked accounts.

**Stage 3. Switch to Google-only** when every active user shows ✓.

1. Confirm how active sessions are stored before scheduling the sign-out:

   ```bash
   docker compose -f docker-compose.prod.yaml exec php php artisan tinker --execute='dump(config("session.driver"), config("session.connection") ?: config("database.default"), config("database.default"), config("session.table"));'
   ```

   The command below clears the configured sessions table on the default database
   connection. Verify that the driver is `database`, both connections match and
   the table holds the active sessions. If production uses a different store,
   arrange its invalidation before cutover.
2. Set `AUTH_PASSWORD_LOGIN=false` in `/pdp/PDP/.env` and recreate `php` with
   the running release tag. Repeat the effective configuration check. Expect
   password login off and Google login on. In a private window check the single
   Google button and corporate hint, sign in, and reopen the same PDP.
3. Sign everyone out once, so old sessions and remember-me cookies (they last for
   months) stop working:

   ```bash
   docker compose -f docker-compose.prod.yaml exec php php artisan pdp:logout-everyone --force
   ```

4. Reopen a protected page in a previously active session and confirm it asks for
   sign-in. Sign in again through Google. For a guest, the old registration,
   forgot-password, emailed reset, password settings and password confirmation
   links should all lead to `/login`. Settings should omit Password.

From then on, when IT suspends someone's Google account, they can no longer sign in,
and their open PDP session ends at most `SESSION_LIFETIME` (120) minutes after their
last action.

**Rollback / emergency access:** set `AUTH_PASSWORD_LOGIN=true`, recreate `php`
with the same release tag, and verify password sign-in. Passwords are kept in the
database. Anyone signed out during cutover will need to sign in again.

## Limitations

- Accounts are matched by Google's account id (`sub`) first, then by email. A PDP
  email that doesn't match the Google address creates a separate account (see Stage 2).
- With password login off, nobody can delete their own account; an administrator
  does it in the database.
- There is no instant block for a person who has left; their session runs out on its
  own (see Stage 3).
