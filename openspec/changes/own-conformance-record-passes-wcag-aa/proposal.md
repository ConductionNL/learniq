---
kind: spec
---

# Learniq's own conformance record passes WCAG 2.1 A and AA

## Why

Matrix row `gov-wcag-aa` ("Meet WCAG 2.1 AA and show the evidence on request") was task 2.15 of `capability-rows-say-what-they-do`. The evidence half is built (`accessibility-evidence`: per-criterion records, limitations, the public statement), but learniq ships no `AccessibilityCriterionResult` rows for its own screens, so no criterion is recorded as passing.

Decision of 30 Nov 2026 02:45Z (coordinator, delegated by Ruben; FINISH-ORDER.md DECISIONS, option c): this row moves to its own change, and `capability-rows-say-what-they-do` archives with the row not built. No unaudited pass rows: a criterion is recorded `pass` only from an audit that was actually run.

## What changes

- The requirement "Learniq's own conformance record shows every WCAG 2.1 A and AA criterion as passing" moves here from `capability-rows-say-what-they-do` (spec delta `accessibility-evidence`), unchanged.
- An audit of learniq's own screens (axe plus a manual pass per criterion) against a live instance, its fixes, and the shipped result rows drawn from that audit.

### Matrix rows (`learniq` `openspec/parity/capabilities.json`)

| row | capability | spec | requirement |
|---|---|---|---|
| `gov-wcag-aa` | Meet WCAG 2.1 AA and show the evidence on request. | `accessibility-evidence` | Learniq's own conformance record shows every WCAG 2.1 A and AA criterion as passing |

The row stays `specified` with `built.plan` pointing here until every task below is done.

## Out of scope

- Writing `pass` rows without an audit behind them.
- The evidence model itself (built, `openspec/specs/accessibility-evidence`).
