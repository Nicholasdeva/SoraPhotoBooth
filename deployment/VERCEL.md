# Vercel deployment with Docker

This project uses Vercel's container runtime through `Dockerfile.vercel` and `vercel.json`. The existing root `Dockerfile`, Caddy examples, and Windows launcher remain for local and current non-Vercel deployments.

## Runtime

- PHP 8.3 with Laravel's required extensions, PostgreSQL PDO, GD, and ZIP.
- Apache serves Laravel from `public/`; `.htaccess` forwards application routes to `public/index.php`.
- Node 22 and `npm ci` compile the Vite assets during the image build.
- Composer installs the locked production dependencies. No migration is run when the container starts.
- The container listens on Vercel's `PORT` environment variable.
- Laravel cache, sessions, and queues default to database-backed stores. Request-local temporary files and compiled views may use the container filesystem, which is ephemeral.

## Required Vercel environment variables

Use `deployment/vercel.env.example` as the variable-name checklist. Set secrets in Vercel Project Settings, not in Git.

- `APP_ENV=production`, `APP_KEY`, `APP_DEBUG=false`, and `APP_URL` set to the public HTTPS domain for this deployment.
- `DB_CONNECTION=pgsql` and either `DB_URL` or `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for managed PostgreSQL.
- `FILESYSTEM_DISK=s3` (AWS or another compatible service) or `FILESYSTEM_DISK=r2` (Cloudflare R2), plus `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, and `AWS_BUCKET`. For R2 also set `AWS_ENDPOINT` to the account endpoint. Set `AWS_USE_PATH_STYLE_ENDPOINT=true` if required by the selected object-storage provider.
- `CACHE_STORE=database`, `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `QUEUE_CONNECTION=database`, and `LOG_CHANNEL=stderr` are recommended for this runtime.

The production entrypoint fails fast if SQLite, container-local file storage, missing application secrets, or missing external storage credentials are configured. Keep the object-storage bucket private; the application serves protected media through Laravel routes.

## Database preparation

Provision PostgreSQL and object storage before directing traffic to the deployment. Apply the repository's reviewed Laravel migrations to the managed database as a separate, deliberate operation before serving production requests. The container build and startup never migrate or modify the database.

Generate `APP_KEY` with the Laravel CLI in a trusted environment and set it as a Vercel secret. Never copy the local `.env` into Vercel. `.dockerignore` excludes `.env*`, local SQLite databases, local media, and local build output from the image context.

## Validation and deployment

Vercel detects `Dockerfile.vercel`; `vercel.json` selects the container framework. After setting environment variables and linking the Vercel project, validate with the Vercel CLI (`vercel build`) before choosing to deploy. This repository change does not deploy the project.
