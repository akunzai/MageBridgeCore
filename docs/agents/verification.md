# Verification

How an agent exercises a change in this repo before it reaches review.
Human setup narrative lives in `README.md`; this file holds only what
an agent needs.

## Starting the environment

```sh
composer test
```

<!-- drift:forge github -->
<!-- drift:entrypoint-cmd composer test -->

It never prompts. A step needing a human aborts non-zero naming the
prerequisite — see Human prerequisites below.

**Proof it ran**: PHPUnit tests exit 0 reporting `OK (658 tests, 1104 assertions)` or all unit tests passing.

## Checks

Composer scripts define the primary gate; see `composer.json` for task definitions.

| What | Command |
| --- | --- |
| Fast unit tests (gate) | `composer test` |
| Single unit test file | `composer test -- tests/Unit/Helper/UrlHelperTest.php` |
| Code style check | `composer lint` |
| Code style automatic fix | `composer fix` |
| Static analysis | `composer exec phpstan -- analyse --memory-limit=1G` |
| Extension package build | `composer bundle` |
| E2E test suite (Playwright) | `cd e2e && bun install && bun run --bun test` |

**A flaky test gets its cause fixed.** A sleep, a retry until green, or a
skip only hides it. Where the cause cannot be found, delete the test and say
why in the request, so the gap is on the record rather than in the suite.

## Human prerequisites

Run once, by a person. The start command fails until they are done.

- [ ] Install a container engine and start it: `bin/php` and `bin/composer` run PHP and Composer in it (the engine of `CONTAINER_COMPOSE`, else Docker)
- [ ] Install toolchain: `mise install` (Bun, and `bin/` on the `PATH`)
- [ ] Generate dev-stack TLS materials without `sudo`: `.devcontainer/generate-certs.sh .secrets` (trusting the CA in a browser is in `.devcontainer/README.md`; `*.dev.localhost` needs no `/etc/hosts` entry)

## Ports

Traefik binds host ports `8080` (HTTP) and `8443` (HTTPS) on loopback (`127.0.0.1`), avoiding collisions with host-level services and rootless container engines (such as Podman). This stack is reached by hostname with port 8443 (`www.dev.localhost:8443`, `store.dev.localhost:8443`). The host resolves `*.dev.localhost` to loopback, so no `/etc/hosts` entry is required. **Only one agent runs the environment at a time.** Nothing enforces this: check `docker compose -f .devcontainer/compose.yml ps` shows it down before starting.

## Changes that need a deployed environment

These cannot be verified locally. Open the request as a draft, run the
workflow, then verify against CI:

- Multi-version Joomla 5 & 6 matrix: `.github/workflows/e2e.yml` runs on its own only for `e2e/**` changes; for any other change run `gh workflow run e2e.yml --ref <branch>` and cite that run
- Live production Magento connections & payment gateways: live external services cannot run locally

Evidence from that environment cites the pipeline or deployment id and
the commit SHA, and is treated as containing real data: mask, crop, or
use a dedicated test account.

Agent may deploy to it: **no**.
Credentials come from GitHub repository secrets.

## Capturing evidence

- Recording: Playwright trace and video artifacts (`e2e/playwright-report`) — fallback: test terminal output and summary
- Screenshots: Playwright failure screenshots (`e2e/test-results`)
- UI locale: **`en`**. The extension UI is English. Browser automation
  defaults to `en-US`, which matches. Captions follow English.

**This document is where the capture rules live**, and the request
document points here rather than restating them. A capture taken on the
developer's own machine carries their account's data, username, and home
paths as readily as a shared environment does. Assert on the frame, a
marker, or fixture data, and crop or mask what the tool happened to be
showing.

For a change behind a mode switch or feature flag, confirm the far end
received the call. A healthy container and a green build are not
evidence that an integration is wired up.

## Not verified

- Live third-party payment gateways and production Magento stores: covered by unit mocks and fixture data.
- Full multi-version Joomla matrix (versions in `.devcontainer/joomla/versions.json`): local runs cover one version; the CI run above covers both.

A gap you could have closed is not a gap. Run the check whose dependency
you have already seen running, and report a check you skipped as untried,
rather than recording it here as one this repo cannot run.
