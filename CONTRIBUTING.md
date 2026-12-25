# Contributing to Flotille Manifest

Thank you for looking. Flotille Manifest is young, written with AI help, and I maintain it mostly alone: reviews from human developers are the most useful contribution right now.

## Ways to help

- **Review the code**: security, privacy of members' data, payments, performance, accessibility, WordPress best practices. Open an issue describing what you found, with file and line.
- **Test on your setup**, especially what I do not test daily: large directories (thousands of entries, many types and fields), filters and maps with your own Photon or tile server, the Pixel Wall with a finger and with the keyboard, payments through FluentCart and its gateways, single sites and networks, Nginx, object caches, right-to-left languages.
- **Report bugs**: what you did, what you expected, what happened, WordPress and PHP versions, other active plugins, and anything in `debug.log`.
- **Suggest features**: open an issue first. The plugin builds on what WordPress core already offers (block templates, the Query Loop, block bindings, the Interactivity API), so the first question is often "can core already do this?".

**Security issues are never reported in public issues.** See [SECURITY.md](SECURITY.md).

## Before a pull request

Please open an issue first, so we can agree on the approach. Then:

- Target WordPress 7.2+ and PHP 8.4+.
- Never modify WordPress core or third-party plugins (FluentCart and FluentCRM included): hooks, filters and public APIs only.
- Follow the naming conventions (prefix `flotille_manifest`, `Flotille\Manifest` namespace, `flotille-manifest` text domain and block namespace).
- All user-facing strings translatable, US English, `sprintf` with numbered placeholders and `/* translators: */` comments.
- No external request without the site owner's opt-in; no telemetry; no custom table besides the relations and claims tables.
- Check capabilities and ownership for every action; nonces; sanitize input, escape output; amounts always from the server.

## Checks

Every pull request must pass the repository's CI (`.github/workflows/ci.yml`). [README.md](README.md) says what it runs and how to run the same checks locally.

## AI-assisted contributions

My own work is written with Claude Code and says so in each commit (`Co-Authored-By`). If you use AI tools, please say so in your pull request too. Either way, you are responsible for having read, run and understood what you submit.

## License

By contributing, you agree that your contribution is licensed under GPL-2.0-or-later, like the rest of the project.
