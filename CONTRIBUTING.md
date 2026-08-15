# Contributing

Open an issue before a large behavioral change. Keep the connector no-code for
merchants, minimize order data, preserve idempotency and do not log connector
tokens or customer data.

1. Fork the repository and create a focused branch.
2. Run `npm ci`, `npm run env:start` and `npm run check`.
3. Describe native testing and privacy impact in the pull request.
4. Update `CHANGELOG.md` for user-visible changes.

Contributions are accepted under GPL-2.0-or-later, the project licence.

