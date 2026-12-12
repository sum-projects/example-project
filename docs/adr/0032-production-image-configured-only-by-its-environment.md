# 0032. The production image is configured only by its environment

Status: Accepted (2026-12-12).

## Context

The `prod` stage of the Dockerfile ran `composer dump-env prod`, as the Symfony recipe suggests. That compiles `.env` into `.env.local.php`, and `.env` holds the development defaults: the password `!ChangeMe!` of PostgreSQL and RabbitMQ, the host names of the Compose stack, an empty `APP_SECRET`. A container started from the image without a setting therefore ran on a development default instead of failing, and the image also kept `.env` and Composer.

Milestone M6 asks for a production image without development defaults.

## Decision

- The Dockerfile has a `build` stage, which alone has Composer. It installs the dependencies without the dev packages, dumps an authoritative class map, and warms the cache. The warmup boots the console, which reads its settings, so it runs while `.env` is still there. Then `composer dump-env prod --empty` writes a `.env.local.php` that holds only `APP_ENV=prod`, and `.env` is removed.
- The base stage sets `APP_SHARE_DIR=var/share` for every stage, and the `prod` stage adds `APP_ENV=prod`. Both describe the image and not a deployment. The kernel compiles its directories (`APP_SHARE_DIR`, `APP_CACHE_DIR`, `APP_BUILD_DIR`, `APP_LOG_DIR`) into the container when the cache is warmed, so they are fixed in the image and a deployment does not change them.
- The `prod` stage copies `/app` from `build` onto the base image, with only `var/` owned by the unprivileged user `app`, which runs the image. It removes the compiler and the other build dependencies of the extensions (`$PHPIZE_DEPS`) and the extension installers, and has no Composer, no Xdebug and no `.env`.
- Every other setting comes from the environment the container runs in. A missing one fails the process with `Environment variable not found` the first time it is read. The console reads the settings of the telemetry when it boots, so no console command starts without them. The Caddyfile has no default site address either: without `SERVER_NAME` Caddy refuses its configuration and does not start, where it used to serve `localhost`.
- `make prod-check` builds the image and checks it: a user other than root, the production `php.ini`, no Composer, no Xdebug, no compiler, no extension installer, no `.env`, and a `.env.local.php` with `APP_ENV` alone. It then starts the image beside the running stack, with the settings of the `php` container and a random `APP_SECRET`, and requires `/health` to answer 200 with every check `ok`; when it does not, it prints the last answer and the container's log. CI runs it on every push.

## Alternatives

- **Keep `dump-env prod` and override in the deployment.** This is the recipe's default and is faster at boot by a few file reads. A setting the deployment forgets silently takes the development value, which is the defect M6 removes.
- **Keep `.env` in the image and empty its values.** That puts a second, image-only `.env` in the repository and lets the two drift apart.

## Consequences

- A deployment has to give every setting listed in the [infrastructure document](../05-infrastructure.md#configuration); nothing falls back to a default.
- The cache in the image was warmed with the development values of `.env`. Apart from the kernel's directories, which the image fixes on purpose, every setting is an `%env()%` placeholder resolved when it is read; `make prod-check` proves the warmed image runs on other values.
- The `dev` stage installs Composer itself, because the base stage no longer does.
