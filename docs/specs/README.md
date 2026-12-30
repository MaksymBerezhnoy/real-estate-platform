# Specifications

The specifications in this directory are the contracts of the project: what each part promises
to visitors, editors, operators and to the other parts. The code, the tests and the
specification of a feature must agree. When they do not, one of them has a defect.

The first set was written on 2026-12-30 from the existing code (`main` at `26a3a7b`), the pull
request descriptions, the plan and the prototype. Each specification says which commit it was
verified against.

## How to use them

- Before changing a feature, read its specification. Before building a new feature, write its
  specification from [the template](_spec-template.md) and have the owner approve it.
- A pull request that changes behavior described in a specification updates that specification
  in the same pull request, including the "Last updated" date and the acceptance criteria.
- A specification describes behavior and names (routes, parameters, hooks, options, meta keys,
  block attributes, stores). It does not describe history: that is in Git and in pull requests.
- "Known limits and open decisions" lists what was accepted as it is and what waits for the
  owner. Closing such a point removes it from the list.
- In "Acceptance criteria" a checked box means that the statement holds on `main` and an
  automated test covers it. An unchecked box names what is missing: a test or the feature.
- [The plan](../project-plan.md) keeps the stages, the order of work and the definition of done
  of each stage. The specifications keep the contracts. When they differ on behavior, the
  specification is right and the plan is corrected.

## Numbering

| Range | What |
| --- | --- |
| 0001-0099 | Platform: project-wide contracts and large-scale features |
| 0100-0199 | Modules of the plugin: services, REST, WP-CLI, admin |
| 0200-0299 | Compatibility |
| 1000-1999 | Blocks, editor panels and other separate UI elements |
| 2000-.... | Refactoring and new isolated features |

A variation of an existing specification takes its number with a letter: `0102a`.

## Index

### Platform

| Spec | Covers |
| --- | --- |
| [0001 Platform overview](0001-platform-overview.md) | The product, its stages, the architecture, frozen names, decisions already made |
| [0002 Property data model](0002-property-data-model.md) | The property post type, taxonomies, typed meta, which properties are public |
| [0003 Languages and translations](0003-languages-and-translations.md) | Ukrainian and English with Polylang, the switcher, translation files |
| [0004 Theme design system](0004-theme-design-system.md) | The block theme, `theme.json`, the header, the footer, shared styles |
| [0005 Site pages and templates](0005-site-pages-and-templates.md) | Home, catalog, property page, map search, agencies, mortgage, about, 404 |
| [0006 Quality gates and CI](0006-quality-gates-and-ci.md) | Linters, static analysis, test suites, load and Lighthouse checks, benchmarks |
| [0007 Environments and deployment](0007-environments-and-deployment.md) | Bedrock, DDEV, configuration, the object cache, deployment of the demo site |

### Modules

| Spec | Covers |
| --- | --- |
| [0100 Property search index](0100-property-search-index.md) | The index table, building a row, synchronization, the rebuild |
| [0101 Search index operations](0101-search-index-operations.md) | Status and rebuild through WP-CLI, REST, Site Health and the admin page |
| [0102 Property search API](0102-property-search-api.md) | The search service and the public REST search route |
| [0103 Demo data generator](0103-demo-data-generator.md) | `wp mbre generate`, reference data, the photo set |
| [0104 Property media](0104-property-media.md) | Property photos, image sizes, WebP, alternative texts |
| [0105 SEO](0105-seo.md) | Robots rules, descriptions, canonical addresses, schema.org, link previews |
| [0106 AI search phrase parser](0106-ai-search-phrase-parser.md) | The language model behind an interface and the REST parse route |

### Blocks and UI

| Spec | Covers |
| --- | --- |
| [1000 Property card](1000-property-card.md) | Card data rules and the `mbre/property-card` block |
| [1001 Property grid](1001-property-grid.md) | `mbre/property-grid`: the catalog, filters, sorting, pages, similar properties |
| [1002 Property search form](1002-property-search-form.md) | `mbre/property-search`: the search form and its AI mode |
| [1003 Property gallery](1003-property-gallery.md) | `mbre/property-gallery`: photos of a property and the viewer |
| [1004 Property summary](1004-property-summary.md) | `mbre/property-summary`: price, facts and the agency of a property |
| [1005 Mortgage calculator](1005-mortgage-calculator.md) | `mbre/mortgage-calculator` |
| [1006 Agencies block](1006-agencies-block.md) | `mbre/agencies` |
| [1007 Photo story](1007-photo-story.md) | `mbre/photo-story`: the scroll scene of the home page |
| [1008 Property map](1008-property-map.md) | `mbre/property-map`: the map, price markers, the card list, a drawn area |
| [1009 Property editor panels](1009-property-editor-panels.md) | The property fields panel, the photos panel, block previews in the editor |

Stage 3 (Multisite with an aggregator) has no specification yet. It is written and approved
before the work on the stage starts.
