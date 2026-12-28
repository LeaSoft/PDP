# 📘 PDP

Laravel 12 + Vue 3 (Inertia, Vite) in **Docker**: `make` lists every command.

---

## 🧪 Development

### ▶ Start

You need Docker with Docker Compose, and GNU Make.

```bash
make dev-up   # build, migrate and start; creates .env with a fresh APP_KEY on the first run
```

Services:

* `nginx`: the app on [http://localhost:8080](http://localhost:8080)
* `php`: PHP-FPM
* `vite`: the Vite dev server with hot reload, port 5173
* `scheduler`: `php artisan schedule:work`
* `mysql`: port 3306, on this machine only
* `phpmyadmin`: [http://localhost:8081](http://localhost:8081)
* `migrate`: applies the migrations before the others start, then exits

### 📝 Code Mount

The repository is mounted at `/var/www/html`, so edits are live. `vendor` and `node_modules`
come from the image: after a change to `composer.lock` or `package-lock.json`, run
`make dev-up` again.

### 🔧 Common Commands

```bash
make artisan CMD="route:list"
make migrate
make dev-logs S=php
make dev-shell                              # a shell with PHP, Composer and npm
make exec CMD="composer require <pkg>"      # then make dev-up
make check                                  # ESLint, Prettier, vue-tsc and PHPUnit, as in CI
make dev-clean                              # stop + clear DB
```

### Coming from the setup with `docker compose up`

The development stack has a project name of its own, `pdp-development`, so it can never
replace production containers. Stop the previous stack once with
`docker compose -p pdp down`; its database stays in the `pdp_mysql_data` volume.

---

## 🚀 The production images, locally

```bash
make smoke   # build them, migrate, start and probe them in a project of their own, then remove it
```

`docker/Dockerfile` builds both: `runtime` (PHP-FPM as a non-root user, also the scheduler and
the migrations) and `nginx` (non-root, port 8080, with the built assets). `compose.yaml` is
what every environment shares; `docker/<environment>.yaml` goes on top.

---

## 🚢 Deployment

`.github/workflows/deployment.yaml` runs on every push to `main`:

1. **🧪 App | PHPUnit** builds the assets and runs the suite (SQLite in memory). Pull requests run only this job, so a red test is seen before the merge.
2. **🐳 Images** build `pdp-php` and `pdp-nginx`, tagged with the commit SHA and `latest`. Nothing is built when the tests fail.
3. **🚢 Deploy** connects over SSH, resets `/pdp/PDP` to that commit, runs the one-shot `migrate` service with the new image, then starts both images with `IMAGE_TAG` set to the SHA and waits until every container is healthy. The image carries the same value as `APP_VERSION`. A failed migration stops the deploy with the old version still serving.
4. **🩺 Health** waits up to two minutes until `https://pdp.leasoft.co/api/health` answers `"status":"ok"` with this commit as its `version`. Otherwise the deploy is red.

A push that changes only documentation deploys nothing. `.github/workflows/rollback.yaml` brings an older commit back by hand (see [docs/runbook.md](docs/runbook.md)).

Required GitHub secrets: `SERVER_HOST`, `SERVER_USER`, `SERVER_SSH_KEY`, `SERVER_PORT`, and optionally `SERVER_FINGERPRINT` (the server's ECDSA host key, `SHA256:…`; empty leaves it unchecked). The server stores no GitHub or GHCR credentials: every run brings its own `GITHUB_TOKEN`, which dies with the job. For a pull by hand, `docker login ghcr.io` with your own `read:packages` token first and `docker logout ghcr.io` after.

## 🩺 Monitoring

`GET /api/health` is public and holds nothing sensitive:

```json
{"status":"ok","checks":{"database":"ok"},"version":"<commit SHA>","timestamp":"2026-11-18T09:00:00Z"}
```

It answers `503` with `"status":"degraded"` and `"database":"error"` when MySQL does not respond. The reason goes to the container's log only. The route sits outside the `web` group, so the checks start no sessions and set no cookies. Laravel's own `/up` stays as it was.

The DevOps platform (`devops.leasoft.co`) checks this route every minute. What to do when it raises an alert is in [docs/runbook.md](docs/runbook.md).

---

## 🔐 CSRF + Sanctum (коли фронтенд на іншому домені)

Щоб уникнути помилки "CSRF token mismatch" у випадку, коли фронтенд (Vite build) розміщений на іншому домені/субдомені, налаштуйте наступне:

1) Налаштування .env бекенду (Laravel):

- APP_URL=https://api.example.com
- SESSION_DRIVER=cookie
- SESSION_DOMAIN=.example.com            # з крапкою попереду — дозволяє cookie для всіх субдоменів
- SESSION_SAME_SITE=none                 # потрібен для крос-доменного обміну cookie
- SESSION_SECURE_COOKIE=true             # обов'язково для HTTPS, щоб SameSite=None працював
- SANCTUM_STATEFUL_DOMAINS=app.example.com,frontend.example.com

Примітки:
- Для локалки можна використовувати власні домени у /etc/hosts (наприклад, api.test, app.test) і відповідно виставити SESSION_DOMAIN=.test.
- Після змін .env: php artisan config:clear && php artisan route:clear

2) Налаштування фронтенду (Vite):

- Додайте у .env.vite або .env: VITE_BACKEND_URL=https://api.example.com
- Наш фронтенд використовує загальний хелпер resources/js/lib/csrf.ts, який:
  - викликає GET /sanctum/csrf-cookie з credentials: 'include'
  - зчитує cookie XSRF-TOKEN
  - додає заголовок X-XSRF-TOKEN до не-GET запитів
  - завжди включає credentials: 'include' і Accept: application/json

3) Точки входу на фронті вже оновлені:

- AppLayout.vue, AuthLayout.vue — вибір рівня користувача через fetchJson (Sanctum + XSRF).
- Templates.vue — усі запити переходять на fetchJson, тож працюють крос-доменно.

4) Як перевірити

- Відкрийте SPA на фронтенд-домені (наприклад, https://app.example.com).
- В інструментах розробника перевірте, що перед POST запитами відбувається GET https://api.example.com/sanctum/csrf-cookie (200 OK), а запит POST має заголовок X-XSRF-TOKEN і кукі з доменом .example.com.
- Переконайтесь, що усі запити йдуть з credentials: include.

Додатково:
- За потреби дозволи CORS мають бути налаштовані на бекенді (config/cors.php) для вашого фронтенд-домену. У більшості випадків з Sanctum та stateful доменами достатньо правильних cookie й не потрібні широкі CORS правила для stateful запитів.
