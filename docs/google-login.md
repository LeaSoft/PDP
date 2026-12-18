# Google sign-in

PDP lets people in with their work Google account. Only accounts managed by the
company Google Workspace get in: the server checks, on every sign-in, that Google
reports `email_verified = true`, that the Workspace domain (`hd`) is one of
`COMPANY_EMAIL_DOMAINS`, and that the email is on one of those domains. Personal
Gmail accounts, and personal Google accounts registered on a company address, are
rejected. The first sign-in creates an account with no roles; roles are still
granted in `/admin/users`.

An existing PDP account with the same email is linked on the first Google sign-in
and keeps all its PDPs, mentors, levels and notifications. Linking rotates the
remember-me token and makes the email read-only: it is shown on `/settings` and cannot be changed in the app. With database
sessions on the default connection it also clears the user's previous sessions.

Two-factor authentication in PDP is switched off: the second factor is Google's
2-Step Verification. Ask IT to enforce it in the Workspace admin console.

## Silent sign-in from Hub (`/signin/auto`)

Hub's Services page links to `https://pdp.leasoft.co/signin/auto` when PDP has
the «Auto sign-in» checkbox in the NationL service catalog. Hub passes nothing:
PDP starts the same Google sign-in as the button, only with `prompt=none`.

- Already signed in to PDP: straight to the dashboard, without Google.
- Signed in to Google with one Workspace account: back in PDP without a click,
  after the same checks as the button (verified email, `hd`, domain).
- Google cannot answer silently (`login_required`, several accounts, consent):
  the plain login page, without an error. A short-lived marker in the session
  (two minutes, removed by the callback and by the button) tells this apart
  from a real failure, which is still shown.
- Google sign-in not configured: the login page.

The route is public and rate limited (20 requests a minute) and takes no
parameters, so it never becomes a return address after sign-in.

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
GOOGLE_CLIENT_ID=<client id>
GOOGLE_CLIENT_SECRET=<client secret>
GOOGLE_REDIRECT_URI=http://localhost:8080/auth/google/callback
```

Then run `docker compose exec php php artisan migrate` and open
http://localhost:8080/login. The login page shows the corporate sign-in card
even with empty credentials. Its button is disabled until all three `GOOGLE_*`
values are set. After updating the running PHP configuration, the same button
opens Google using the existing frontend build.

## 3. Production rollout

Corporate Google is the only sign-in method in this release. Complete the
account and OAuth checks on the running installation before deploying it.

1. Set the three `GOOGLE_*` values in the server's `/pdp/PDP/.env`, with
   `COMPANY_EMAIL_DOMAINS=leasoft.org` and the registered callback
   `https://pdp.leasoft.co/auth/google/callback`. Apply the configuration to the
   running PHP container using the current release's `IMAGE_TAG` from the
   [runbook](runbook.md).
2. In `/admin/users`, compare every unlinked active user's PDP email with their
   Workspace address, including administrators. Correct mismatches before the
   first Google sign-in so the employee keeps the account that owns their PDPs.
   Have an employee open an existing PDP through Google and an administrator open
   `/admin/users`. Confirm the Google column shows ✓ for all active users.
3. Verify the session driver, table and connection. The one-time sign-out
   command clears the configured sessions table on the default database
   connection and resets remember-me tokens. If sessions live in another
   store, arrange to invalidate them there as well.
4. Deploy the release. The deployment workflow does not template `.env` or run
   migrations. Check migration status and apply outstanding migrations with
   `docker compose -f docker-compose.prod.yaml exec php php artisan migrate --force`.
5. In a private window, open `/login`, sign in with Google and check the same
   PDP. Then invalidate the old sessions once:

   ```bash
   docker compose -f docker-compose.prod.yaml exec php php artisan pdp:logout-everyone --force
   ```

6. Reopen a protected page in an old session and confirm it requires sign-in.
   Old registration, password recovery, password settings and confirmation links
   should redirect to `/login`. Old settings links (`/settings/profile`,
   `/settings/password`, `/settings/appearance`) open `/settings` for signed-in users.

If the release must be rolled back, follow the image rollback procedure in the
[runbook](runbook.md). Users whose sessions were invalidated must sign in again.

## Limitations

- Accounts are matched by Google's account ID first, then by email. An unmatched
  address creates a separate PDP user.
- Google's Internal OAuth consent screen can refuse an external user before the
  callback reaches PDP.
- Suspending an account in Workspace prevents new sign-ins. An existing PDP
  session expires according to its configured session lifetime.
