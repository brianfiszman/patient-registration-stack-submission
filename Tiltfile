# Development orchestration for the Patient Registration Kubernetes environment.
#
# `make dev-up` is the entry point: it prepares the namespace, loads .env into
# the environment, and runs `tilt up`, which reads this file.

# Refuse to apply development manifests to any cluster other than the local
# kind cluster created by `make dev-cluster`. This is the guard that keeps
# `tilt up` away from production contexts.
allow_k8s_contexts('kind-patient-registration')

load('ext://restart_process', 'docker_build_with_restart')

NAMESPACE = 'patient-registration'
RELEASE = 'patient-registration'

# Secrets are read from the untracked .env file, never from version control.
# `make dev-up` exports them before starting Tilt.
app_key = os.getenv('APP_KEY', '')
db_password = os.getenv('DB_PASSWORD', '')

if not app_key:
    fail('APP_KEY is empty. Run `make dev-up`, which loads .env, or export APP_KEY.')
if not db_password:
    fail('DB_PASSWORD is empty. Run `make dev-up`, which loads .env, or export DB_PASSWORD.')

# Digest of the migration files. It is part of the migration Job name, so:
#   - unchanged migrations  -> same Job name -> Helm leaves it alone -> no rerun
#   - changed migrations    -> new Job name  -> new Job runs before the API
# watch_file reloads this Tiltfile whenever a migration file changes.
migrations_revision = str(local(
    'find backend/database/migrations -type f -name "*.php" | sort | xargs cat | openssl dgst -sha256 | awk \'{print $NF}\' | cut -c1-10'
)).strip()
watch_file('backend/database/migrations')

migrate_resource = 'patient-registration-migrate-' + migrations_revision

# ---------------------------------------------------------------------------
# Helm release: owns every Kubernetes resource for the environment.
# ---------------------------------------------------------------------------
k8s_yaml(helm(
    './charts/patient-registration',
    name=RELEASE,
    namespace=NAMESPACE,
    values=['./charts/patient-registration/values-dev.yaml'],
    set=[
        'app.key=' + app_key,
        'postgres.auth.password=' + db_password,
        'migrations.revision=' + migrations_revision,
    ],
))

# ---------------------------------------------------------------------------
# Images and hot reload
# ---------------------------------------------------------------------------
#
# Both images bake their dependencies (Composer / npm) into the image at build
# time. Ordinary source edits are streamed into the running container and never
# trigger a rebuild, a pod recreation, or a rollout.

# PHP has no separate watch process here: `php artisan serve` reads files from
# disk on every request, so a sync is immediately visible on the next request.
# OPcache is disabled for the CLI SAPI, so no stale bytecode is served.
backend_live_update = [
    sync('./backend/app', '/var/www/html/app'),
    sync('./backend/config', '/var/www/html/config'),
    sync('./backend/database', '/var/www/html/database'),
    sync('./backend/routes', '/var/www/html/routes'),
    sync('./backend/resources', '/var/www/html/resources'),
    sync('./backend/public', '/var/www/html/public'),
    sync('./backend/bootstrap/app.php', '/var/www/html/bootstrap/app.php'),
    sync('./backend/bootstrap/providers.php', '/var/www/html/bootstrap/providers.php'),
    sync('./backend/artisan', '/var/www/html/artisan'),
]

docker_build(
    'patient-registration-backend',
    './backend',
    dockerfile='./dev/docker/backend.Dockerfile',
    target='development',
    live_update=backend_live_update,
)

# queue:work boots the framework once and keeps it in memory, so PHP changes
# are only picked up by restarting the worker process. The restart_process
# extension adds a small supervisor to this image that re-executes the
# entrypoint after each sync, so the worker restarts while the pod stays put.
docker_build_with_restart(
    'patient-registration-backend-worker',
    './backend',
    dockerfile='./dev/docker/backend.Dockerfile',
    target='development',
    entrypoint=['entrypoint', 'php', 'artisan', 'queue:work', '--tries=3', '--timeout=60'],
    live_update=backend_live_update,
)

# Vite watches /app and pushes changes over its HMR WebSocket. The port-forward
# keeps that WebSocket reachable from the browser.
docker_build(
    'patient-registration-frontend',
    './frontend',
    dockerfile='./dev/docker/frontend.Dockerfile',
    target='development',
    live_update=[
        sync('./frontend/src', '/app/src'),
        sync('./frontend/public', '/app/public'),
        sync('./frontend/index.html', '/app/index.html'),
        sync('./frontend/vite.config.ts', '/app/vite.config.ts'),
    ],
)

# ---------------------------------------------------------------------------
# Startup sequence and port forwards
# ---------------------------------------------------------------------------
#
# Tilt enforces the dependency chain. A resource is not deployed until every
# resource in its resource_deps is healthy, so the order is:
#
#   postgres -> migrations -> backend -> frontend
#
# and the worker starts alongside the backend, after migrations complete.

k8s_resource(
    'patient-registration-postgres',
    port_forwards=['5434:5432'],
    labels='infra',
)

k8s_resource(
    migrate_resource,
    resource_deps=['patient-registration-postgres'],
    # Run once when the environment starts (and whenever the revision-derived
    # name changes because a migration file changed). Manual trigger keeps Tilt
    # from re-running migrations on unrelated rebuilds or syncs.
    trigger_mode=TRIGGER_MODE_MANUAL,
    auto_init=True,
    labels='infra',
)

k8s_resource(
    'patient-registration-backend',
    resource_deps=['patient-registration-postgres', migrate_resource],
    port_forwards=['8000:8000'],
    labels='app',
)

k8s_resource(
    'patient-registration-worker',
    resource_deps=['patient-registration-postgres', migrate_resource],
    labels='app',
)

k8s_resource(
    'patient-registration-frontend',
    resource_deps=['patient-registration-backend'],
    port_forwards=['5173:5173'],
    labels='app',
)
