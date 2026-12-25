# Deploying Meridian B2B: my setup

One Docker Compose stack on my KVM server (next to `green-veil-cosmetic-shop`), behind Cloudflare.
Background: [ADR-011](docs/adr/ADR-011-shared-kvm-deployment-and-ci-cd.md).

Values to fill in as you go:

| Placeholder | Meaning |
| --- | --- |
| `<server>` | KVM address |
| `<ssh-port>` | SSH port of the KVM |
| `<port>` | HTTPS port for this app: exposed by the host and not used by another app (default `8444`) |
| `<domain>` | One-level subdomain, e.g. `meridian.example.com` |
| `<owner>` | GitHub account, lowercase |

## One-time setup

### 1. GitHub

The server deploys what is on GitHub, not what is on your computer. The local repo has no remote yet, so create an empty repository `meridian-portal`, then:

```bash
git remote add origin git@github.com:<owner>/meridian-portal.git
git push -u origin main
```

This first push starts CI. Its deploy job fails until step 6 is done, which is expected.

### 2. Server

The server needs Docker with Compose v2, `git`, `curl`, `openssl` and `flock`. As root:

```bash
adduser --disabled-password --gecos '' deploy      # skip if the user exists
usermod -aG docker deploy
install -d -o deploy -g deploy /var/www/meridian-portal
```

Then, for the `deploy` user:

- Add your public SSH key to `~/.ssh/authorized_keys`.
- Private repository only: add a read-only deploy key on GitHub so the server can clone and fetch. Connect once with `ssh -T git@github.com` to trust GitHub's host key.
- Private image only: `docker login ghcr.io` with a token that has `read:packages`.

### 3. Cloudflare

1. Add a proxied DNS record for `<domain>` pointing at the server.
2. Set SSL/TLS mode to **Full (strict)**.
3. Create an Origin Certificate and save it as `origin.pem` and `origin.key` (outside the repo).
4. Add an Origin Rule: hostname `<domain>`, rewrite the destination port to `<port>`.

Open `<port>` in the server's firewall.

### 4. Local config

```bash
cp .deploy.env.example .deploy.env
```

Set these in `.deploy.env` (git-ignored):

```dotenv
DEPLOY_HOST=<server>
DEPLOY_SSH_PORT=<ssh-port>
DEPLOY_USER=deploy
DEPLOY_PATH=/var/www/meridian-portal
DEPLOY_REPO_URL=git@github.com:<owner>/meridian-portal.git
DEPLOY_APP_URL=https://<domain>
DEPLOY_PUBLIC_PORT=<port>
DEPLOY_APP_IMAGE=ghcr.io/<owner>/meridian-portal
```

### 5. First deploy

Wait until the CI **Docker image** job for your commit has passed, so the image exists. Then, from the project folder:

```bash
ssh-keyscan -p <ssh-port> <server> >> ~/.ssh/known_hosts
./deploy.sh cert /path/to/origin.pem /path/to/origin.key
./deploy.sh
```

The first run creates `.env` on the server with a new `APP_KEY` and passwords. **Keep a copy of that file somewhere safe**: the backups do not include it.

### 6. Automatic deploys

In the GitHub repo, under Settings, create the environment `production`. Add:

| Type | Name | Value |
| --- | --- | --- |
| Secret | `SSH_HOST` | `<server>` |
| Secret | `SSH_PORT` | `<ssh-port>` |
| Secret | `SSH_USER` | `deploy` |
| Secret | `SSH_KEY` | private key made for CI (its public half goes in `authorized_keys`) |
| Secret | `SSH_KNOWN_HOSTS` | output of `ssh-keyscan -p <ssh-port> <server>` |
| Variable | `DEPLOY_APP_URL` | `https://<domain>` |
| Variable | `DEPLOY_PUBLIC_PORT` | `<port>` |

Optional: the secret `E2E_DISPATCH_TOKEN` starts the `meridian-portal-e2e` suite. Without it, CI only shows a warning.

### 7. Nightly backup

On the server, as `deploy`, run `crontab -e` and add:

```cron
15 2 * * * cd /var/www/meridian-portal && bash backup.sh >> ~/meridian-backup.log 2>&1
```

## Daily use

Push to `main`. CI tests, builds and deploys. To do it by hand:

| Command | What it does |
| --- | --- |
| `./deploy.sh` | Back up, then deploy the latest pushed `main` |
| `./deploy.sh --dry-run` | Show the commands without running them |
| `./deploy.sh status` | Container status |
| `./deploy.sh logs` | Follow the logs |
| `./deploy.sh backup` | Back up now |
| `./deploy.sh pull-backups` | Copy the server backups to `./backups/` |
| `./deploy.sh restore backups/<file>` | Restore a database or files backup |

Run `pull-backups` now and then: backups that stay only on the server are lost with the server.

## Rollback

On the server, in `/var/www/meridian-portal`:

```bash
APP_TAG=<earlier commit sha> bash docker/remote-deploy.sh deploy
```

This changes the image only. Migrations are not reversed; if the old code cannot run on the new schema, also restore the `pre-deploy` database backup. The next push to `main` deploys the newest code again.

## Demo mode

The server's `.env` starts with `APP_DEMO_MODE=true` and `DEMO_RESET_ENABLED=true`: one-click logins, and all data is reset nightly.

**Before real customers use it**, set both to `false` and start from an empty database. Then run `./deploy.sh` and, on the server:

```bash
docker compose exec app php artisan app:create-admin
```
