# Changelog

## Unreleased

- Require carve-php 0.2.1 and use its typed options and immutable AST 3.0 API.
- `.crv` pages in MiDy sites: page index, rendering into the page template, and a `|carve` Latte filter.
- Page metadata from Carve frontmatter (YAML or JSON), a leading level-1 heading as title, and a `summary` region as summary. `excerpt` is read as a summary when `summary` is missing.
