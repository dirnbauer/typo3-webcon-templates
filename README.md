# webcon_templates

Ten beautiful, MIT-licensed site templates for TYPO3 14.3 — imported from their
upstream projects and rebuilt as Fluid 5.3 components, page templates and
Content Blocks. Static HTML; a tiny optional vanilla JS layer; no framework.

Work in progress — see `CHANGELOG.md` and the developer documentation:

- `Documentation/Developer/Architecture.md` — the binding contract (names, layout, decisions)
- `Documentation/Developer/AddingATemplate.md` — the per-template recipe, gates and traps
- `Documentation/Developer/Importer.md` — harvest + import reference
- `Documentation/Developer/JavaScript.md` — the runtime and its modules

## Templates

| Template | Site set | Lab site | Status |
|---|---|---|---|
| Odera (esthetic dental studio) | `Template: Odera` (`webconsulting/webcon-templates-odera`) | `template-odera` → `/templates/odera/` | built and reviewed: one-pager with pinned scroll scenes + 5 inner pages + 2 nav link pages + 404 |
| the other nine | — | — | harvested, not built yet |

## Checks

```bash
composer check          # PHPStan level 8, unit tests, consistency, notices, denylist
npm run test:js         # node --test (Node >= 22)
npm run check:css       # theme.css drift gate
```

In the lab, run the same through ddev (see Architecture.md §12).
