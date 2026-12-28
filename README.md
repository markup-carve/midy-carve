# Carve for MiDy

[![CI](https://img.shields.io/github/actions/workflow/status/markup-carve/midy-carve/ci.yml?branch=main&style=flat-square)](https://github.com/markup-carve/midy-carve/actions)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.5-8892BF.svg?style=flat-square)](https://php.net)
[![License](https://img.shields.io/badge/license-MIT-green.svg?style=flat-square)](LICENSE)

Adds [Carve](https://markup-carve.github.io/carve/) pages to sites built with [MiDy](https://github.com/Crell/MiDy). A `.crv` file in `routes/` becomes a page, next to MiDy's own Markdown, Latte, PHP and static pages. Templates get a `|carve` filter.

## Install

```sh
composer require markup-carve/midy-carve
```

Register it in your app class, which extends MiDy:

```php
namespace App;

use Crell\MiDy\MiDy;
use DI\ContainerBuilder;
use MarkupCarve\MiDy\CarveSupport;

class App extends MiDy
{
    protected function extendContainer(ContainerBuilder $containerBuilder): void
    {
        CarveSupport::register($containerBuilder);
    }
}
```

`register()` takes carve-php `Options` as a second argument, for example `new \MarkupCarve\Carve\Options(headingShift: 1)`. They apply to pages and to the filter, parser extensions and include resolvers too. MiDy checks only the `.crv` file itself for changes, so a change to an included file alone does not refresh the page index or a browser's cached copy.

For a layout that does not write the page title, pass `keepTitleHeading: true` as the third argument. A leading level-1 heading still supplies the page title, but remains in the rendered body. Use `headingShift` in the second argument if the body heading needs a different level.

## Pages

A `.crv` page uses the same page template as a Markdown page: `page.latte`, or the `template` set in the frontmatter or in `folder.midy`. MiDy's ordering prefixes, `folder.midy` defaults, listings and `pageQuery()` work as they do for Markdown.

If `about.crv` and `about.md` share a folder, MiDy groups them as variants of `/about`. Explicit `/about.crv` and `/about.md` requests select their respective files. For `/about`, MiDy visits the variants in stored order; its page title and summary come from the first file in that order. Equal-order files can depend on filesystem iteration order, so the route may serve either variant and the index metadata may come from either file. Use one file per logical path while migrating pages between formats.

```crv
---
title: First post
publishDate: '2026-12-01 10:00:00'
tags: [carve]
---

%% #region summary
This paragraph shows on the page and in listings.
%% #endregion

The rest of the post.
```

Metadata:

- **Frontmatter** is read from Carve's parsed tree. A block without a format name, `---yaml` and `---json` are read. Install `php-collective/toml` to read `---toml` blocks, including TOML 1.0 dates. Without it, TOML metadata is skipped. Other formats are also skipped. The keys are MiDy's: `title`, `summary`, `tags`, `slug`, `hidden`, `routable`, `publishDate`, `lastModifiedDate`, plus any other key, which lands in `other`.
- **Title**: without a `title` key, a level-1 heading that opens the document is the title, and it is removed from the body, because the layout writes the title. Comments may precede it. Links and references to it, such as `[top](#My-title)`, `[text][My title]` and `</#My-title>`, keep working: an empty block with its id takes its place. The heading stays in the body, and the default layout then shows the title twice, in these cases: it holds a footnote, a cross-reference, a snippet or a linked id; another heading or a numbered caption holds a cross-reference to it; a snippet holds a cross-reference to it or any `[text][Heading]` reference; or the page has a reference to it and uses a render profile other than the full one, localized quotes, or an extension that changes the document, such as heading numbers, permalinks or a table of contents. A level-1 heading later in the page is a heading.
- **Summary**: the `summary` key, else the `excerpt` key (the name carve-press and wp-carve use), else the plain text of a `summary` region. The region markers render nothing, so the text stays on the page.

Quote dates in YAML. MiDy reads an unquoted `2026-12-01 10:00:00` as a number and rejects it.

Frontmatter that cannot be read, or that holds a value of the wrong type, leaves its page out of the site: the page returns 404 and the other pages of the folder keep working. The error is logged with the file name. MiDy's default `Psr\Log\LoggerInterface` discards messages, so define another logger in `extendContainer()` to see it. The page is back once the file is corrected. Until then, a file of another type with the same name still answers, but MiDy may show it without its title.

For TOML frontmatter, install the optional parser with `composer require php-collective/toml`. TOML dates may be unquoted:

```crv
---toml
title = "First post"
publishDate = 2026-12-01T10:00:00Z
tags = ["carve"]
---

The post body.
```

## The `|carve` filter

```latte
{$teaser|carve}
```

The filter removes the indentation the lines share before rendering, like MiDy's `|markdown`.

## Render cost

Run the page benchmark after installing development dependencies:

```sh
vendor/bin/phpbench run benchmarks/RenderPageBench.php --bootstrap=vendor/autoload.php --report=aggregate
```

It serves matching 2,000-word `.crv` and `.md` pages through MiDy with HTTP caching disabled. The app is prepared before timing. On PHP 8.5.13, Callgrind measured 7.97 million instructions per warm Carve request and 8.51 million per Markdown request after subtracting setup. The costs were comparable, so Carve pages continue to render on each uncached request.

## License

MIT. MiDy itself is AGPL-3.0-or-later; a site that uses both is subject to MiDy's license.
