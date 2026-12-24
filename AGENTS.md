# MageBridge Core — Agent Guidelines

MageBridge Core is a Joomla 5/6 extension that bridges Joomla CMS with Magento/OpenMage.

Use `mise install` for the toolchain. PHP and Composer run in a container through `bin/php` and `bin/composer`, which mise puts on the `PATH`, so the container engine must be running; where mise is not activated, call them as `bin/composer test`. Composer scripts define the build and quality checks; `composer bundle` builds the distributable package.

## Pointers

- Docker, live sync, and integration debugging: `.devcontainer/AGENTS.md`
- Unit-test conventions and gold-standard tests: `tests/AGENTS.md`
- Playwright E2E conventions and gold-standard tests: `e2e/AGENTS.md`
- Joomla implementation patterns: `docs/agents/development-patterns.md`
- Plugin service providers: `docs/agents/plugin-providers.md`
- Joomla 5/6 path compatibility: `docs/agents/joomla-v6-compat.md`
- Repository gotchas: `docs/agents/lessons-learned.md`
- When filing or triaging an issue, read `docs/agents/issue-tracker.md`
- When opening a pull or merge request, read `docs/agents/pull-request.md`
- Before running or reporting verification, read `docs/agents/verification.md`
- Triage labels: `docs/agents/triage-labels.md`
- Domain docs (single-context): `docs/agents/domain.md`

## Project Constraint

Write code, PHPDoc, commits, and Markdown in English.
