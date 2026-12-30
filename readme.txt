=== blockstudio ===
Contributors: dnnsjsk
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 7.7.17
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The block framework for WordPress.

== Description ==

Create custom WordPress blocks by dropping a `block.json` and a PHP template into a folder. No JavaScript, no React, no build step.

= Features =

* **27 field types** including text, repeater, tabs, classes, color, files, and more
* **PHP, Twig, and Blade templates** with the same `$a` variable across all languages
* **File-based pages** that explicitly sync file templates into native WordPress block content
* **File-based patterns** registered from template files without any PHP registration code
* **Extensions** to add custom fields to any core or third-party block via JSON
* **Tailwind CSS v4** compiled server-side via TailwindPHP with automatic caching
* **Storage** to persist field values in post meta or site options, queryable via WP_Query and REST API
* **Asset pipeline** with SCSS compilation, ES module imports from npm, and automatic minification
* **Scoped styles** that only load when a block is on the page
* **HTML-to-block parser** with custom element mapping
* **SEO integration** with Yoast SEO and Rank Math content analysis
* **Bundled UI library** with 59 headless components under the `bsui` namespace, powered by the Interactivity API
* **50+ PHP and JS hooks** for customizing every aspect of the framework

= Installation =

**Composer (recommended):**

`composer require blockstudio/blockstudio`

Composer installations receive updates through Composer. The built-in updater is automatically disabled.

**Manual:**

Download the latest release zip from [GitHub Releases](https://github.com/inline0/blockstudio/releases), upload to your plugins directory, and activate. Manual installations receive automatic update notifications in the WordPress dashboard.

= Requirements =

* PHP 8.2+
* WordPress 6.7+

= Links =

* [Documentation](https://blockstudio.dev/docs)
* [GitHub](https://github.com/inline0/blockstudio)
* [Getting Started](https://blockstudio.dev/docs/getting-started)

== Changelog ==

= 7.7.17 =
* Fix: page exports keep the tag form for groups whose anchor is only in the saved markup, and for numeric strings in attributes registered as strings; numeric values in block tags are stored as strings for those attributes (#225, #226)
* Fix: an `id` or `anchor` on a core block in page, pattern, and template sources reaches the root element of its saved markup (#227)
* Fix: a plain `<details>` element in page and pattern sources keeps the content after its summary (#228)
* Fix: a select, checkbox, or radio field in a repeater row shows its own options in the editor when a top-level field has the same id (#223)
* Fix: `{attributes.*}` populate arguments use the default of a referenced field that has nothing stored (#230)
* Fix: the media modal of files fields with `gallery` no longer throws errors, and applies `min` and `max` as other files fields do (#231)
* Security: bundled `league/commonmark` is updated to 2.11.1; some bare URLs and email-like text in Markdown pages are no longer linked, following GitHub's rules (#229)

= 7.7.16 =
* New: `wp bs pages export` and `Pages::export()` write a WordPress page back to a page folder with round-trip verification, alongside `wp bs pages preview`, `Pages::preview()`, and single-folder `wp bs pages sync --dir=<folder>` / `Pages::sync_folder()` (#216)
* Fix: imported block comments with flat `richtext` and `wysiwyg` values hydrate in the editor instead of being cleared on save (#214)
* Fix: editor field panels display declared defaults for fields absent from partially stored blocks instead of treating them as empty (#217, #218)
* Fix: the built-in updater reads a release metadata feed (`blockstudio.json`) attached to each GitHub release instead of querying the GitHub REST API, avoiding anonymous rate-limit errors on shared hosting without requiring a token (#219)
* Fix: WordPress 7.2 compatibility for bundled UI controlled bindings (`data-wp-watch` without unsupported directive suffixes) and KSES-normalized post content comparisons during page resyncs
* Security: bundled `league/commonmark` is updated to 2.10.12 (#220)
* Docs: clarify when WPML picks up an updated `wpml-config.xml` file and document `wp wpml config reload` (#215)

= 7.7.15 =
* Fix: imported block comments with flat field values retain selections and hydrate the editor correctly, saving subsequent edits in the existing nested format without changing WordPress-owned attributes (#208)
* Fix: page sync reports children whose parent is unavailable instead of creating them at the top level or reparenting existing pages (#212)
* Fix: synced page sources outside a symlinked theme stay portable within the WordPress installation, while legacy theme paths still resolve after relocation
* Fix: static prerender build steps can reject a changed state directory before using it, and plans distinguish missing dependency chunks from new routes
* Performance: static prerender plans reuse shared dependency hashes and leave unchanged build artifacts in place
* Performance: optional forked batch prerendering reuses a single WordPress bootstrap, with HTTP fallback
* Performance: cache writes and eviction avoid unnecessary directory scans and filesystem checks
* Performance: Markdown conversion and documentation sanitization reuse cached output for unchanged input
* New: the `blockstudio/tailwind/sources` filter lets pages share a cached stylesheet built from configured source files and directories

= 7.7.14 =
* New: `bs_block_schema()` includes matching saved-value examples from block definitions, excluding editor-only image placeholders (#203)
* Fix: the admin Databases view displays its records table when opening and revisiting schema tabs (#205, #206)
* Fix: version migrations also run for Composer packages loaded by the theme
* Fix: pruning PHP cache files and deleting retired cache trees invalidates their compiled scripts in OPcache before removal
* Fix: configured settings lists replace defaults completely, including empty lists and shorter lists
* Fix: raw Markdown pages support HEAD with matching GET headers, a source-based token estimate, and no response body
* Fix: bundled TailwindPHP 1.8.6 preserves zero units in minified CSS functions and avoids quadratic minifier scanning
* Performance: frequently read options use autoloaded values where appropriate, while large collection configurations and persistent populate-cache versions retain separate caching (#204, #207)

= 7.7.13 =
* New: `bs_block_schema()` describes canonical stored field values as JSON Schema, including matching extensions, groups, repeaters, and resolved options (#199)
* Fix: post meta storage preserves literal backslashes, quotes, and nested values when saving and resaving block fields (#200, #202)
* Fix: meta-backed and custom-post-type database records preserve backslashes across creates, updates, and unrelated record rewrites (#200)
* Security: bundled Symfony YAML and Filesystem libraries are updated to 7.4.23 (#201)
* Fix: prerender cache hits retain `Link` headers and other explicitly allowed response headers through `performance.staticPrerender.replayHeaders`

= 7.7.12 =
* Fix: file-backed pages preserve custom CSS classes in core block attributes and saved HTML, including mapped headings, groups, and button styles, on their next explicit sync (#196)
* Fix: page and pattern sources containing serialized WordPress blocks preserve attributes, nested blocks, and dynamic blocks instead of being reparsed as HTML (#196)
* New: saved-value validation suggests the closest storage key for unknown fields while preserving its machine-readable finding format (#198)
* Fix: custom-field documentation clarifies that override properties replace complete option, condition, and nested-field lists (#197)

= 7.7.11 =
* Performance: frontend asset and component processing avoids repeated full-markup searches for every registered block and field (#193)
* New: saved-value validation reports unknown top-level attributes and misplaced values missing the blockstudio wrapper without changing stored content (#194)
* Fix: RichText and InnerBlocks component tags preserve single-quoted, unquoted, empty, and boolean attributes, including nested RichText field paths (#195)
* Fix: SQLite journal activity no longer invalidates warm block metadata caches while source-file changes remain detected
* New: component pages: a `render` entry in `page.json`, frontmatter, loader entries, or collection defaults renders the page through a renderer registered with `Blockstudio\Page_Renderers`; sync stores one `blockstudio/page` block whose inner blocks are the page's `index.*` slot, and entry or data edits no longer count as page changes
* New: renderer layouts such as `layout.tsx` with an optional `layout.data.php` wrap pages like `layout.php`
* New: `"scope": "site"` collections group standalone pages and apply defaults without changing their keys, URLs, parents, or layouts, while nested collections keep their own manifests
* New: `Assets::register_owner()` gives non-block output, such as renderer assets, block asset processing and once-per-page tags that prerendered documents keep
* New: `schemas/pages.json` describes collection manifests, and PHPStan checks `page.json` render entries and data loaders
* Fix: pages read through a symlinked theme directory keep their layouts and store portable `theme:` paths and prerender dependencies
* New: loader-discovered Markdown pages can share a registered page renderer with loader-level and per-path render defaults
* New: PHPStan checks DOM attribute selectors and Interactivity API directives in React components, including attribute objects
* Fix: PHPStan theme-level diagnostics no longer abort analysis when a missing root or scan limit points to a directory
* Fix: PHPStan recognizes the `cache/namespaceGrace` setting
* Fix: sources containing a single shortcode are stored as a Shortcode block without extra paragraph markup
* Fix: bundled TailwindPHP 1.8.4 improves utility compatibility, class extraction, variant output, and class merging
* Performance: rendering one component page loads only its page data instead of hydrating all synced pages

= 7.7.10 =
* Fix: field schemas and TypeScript definitions include the supported radio, checkbox, code, WYSIWYG, repeater, color, and gradient options (#191)
* New: PHPStan reports unknown built-in field properties in `block.json` and `field.json`, with type-aware typo suggestions and separately suppressible diagnostics (#190, #192)

= 7.7.9 =
* New: fields support `translate: false` to keep technical values and nested container fields out of generated WPML translation configuration (#180)
* New: custom string field types can opt into generated WPML translation configuration through their registration (#187)
* New: `wp bs blocks render` smoke-tests block templates, examples, and explicit field values with structured PHP diagnostics and CI-friendly exit codes (#188)
* Fix: icon requests and saved values can only resolve bundled icon files, including when old cached values exist (#186)
* Fix: Tabler icons and default icon subsets match the bundled files, and failed picker requests can retry (#185)
* Fix: unsupported tabs inside repeaters show an editor notice and PHPStan diagnostic without breaking sibling fields (#183)
* Fix: the field-patterns guide uses the correct tabs configuration and explains its field storage (#184)
* Performance: icon sets load on first picker interaction, share concurrent requests, and no longer create full-set database transients (#185)

= 7.7.8 =
* Fix: RPC, database clients, and realtime polling refresh credentials outside cached page HTML and recover from expired tokens without relaxing access checks (#176)
* Fix: cron documentation distinguishes standalone deactivation from bundled installs and documents host-plugin and theme cleanup hooks (#177)
* New: dynamic islands can opt into signed queried-page context with page-specific fragment caching and read-access checks (#178)
* New: extensions support an exclude list of block names and wildcard patterns in the editor and frontend (#179)
* New: bundled AI-generated translations cover WordPress-supported locales and regional variants while preserving the existing German and formal German translations
* Performance: warm frontend builds reuse resolved asset metadata and module stylesheet lists while preserving request-time URL and disable filters (#173)
* Performance: small cache payloads use OPcache-friendly PHP arrays when supported, with bounded compressed fallbacks and a `blockstudio/cache/compress` filter (#174)
* Performance: unchanged resolved settings reuse their request-local fingerprint while reloads and mutable values remain correctly invalidated (#175)

= 7.7.7 =
* New: `bs_is_buffering()` reports whether Blockstudio is buffering the frontend response, so themes can choose the correct stylesheet loading path (#157)
* New: `bs_block_values()` reads a stored block's transformed field values, defaults, and matching extension fields without running its template (#160)
* New: `bs_strip_render_markers()` removes registered block markers from HTML sent outside the buffered page without stripping other comments (#161)
* Fix: selects populated with dynamic attribute arguments preserve saved selections and their configured return formats when rendered (#156)
* Fix: dependent populated fields resolve nested arguments and re-fetch options using the current editor values (#156)
* Fix: dependent selects preserve configured defaults and fallbacks, including single-option objects and matching static labels (#171)
* Fix: synced page sources use portable theme locations and resolve legacy paths across CLI, web-server, and deployment roots without request-time synchronization (#172)
* Fix: component-filter documentation describes the registered block argument and uses an HTML attribute string for `useBlockProps` (#159)
* Fix: the bundled dependency inventory lists every packaged library for security and SBOM tooling (#158)
* Fix: release downloads no longer include stale development source maps (#166)
* Fix: files-field examples use the actual attachment keys and image-size dimensions (#167)
* Fix: attribute render-filter examples handle one field value and register all three callback arguments (#167)
* Fix: quoted angle brackets in editor component props no longer truncate attributes or JSON values (#168)
* Performance: files fields can resolve fewer image sizes through `blockstudio/blocks/attributes/files/sizes`, preserving WordPress image URL filters and existing output by default (#162)
* Performance: post content primes files-field attachments across blocks, repeaters, and matching extensions in batches instead of loading each block's attachments separately (#163)
* Performance: repeated settings reads reuse their file check for one second while explicit reloads, path changes, and database-only settings remain immediate (#164)
* Performance: frontend `useBlockProps` processing skips a redundant HTML pass while preserving editor markers and rendered markup (#165)
* Performance: editor markup uses the browser's native parser to reduce the initial bundle while preserving component props, JSON values, and table fragments (#168)
* Performance: code, classes, attributes, and WYSIWYG editors load on first use, keeping their shared libraries out of the initial editor download (#169)
* Performance: optional `assets.inlineLimit` inlines small frontend block stylesheets within a page-wide byte budget while preserving cascade order and keeping unsafe CSS linked (#170)

= 7.7.6 =
* New: `bs_is_editor()` and `bs_is_preview()` expose the same render mode as template variables to theme helpers and filters (#140)
* New: WPML configuration uses translated link labels and supports custom translation-editor labels through `blockstudio/wpml/config/label` (#142)
* Fix: blocks rendered outside the main query receive their post ID from block context, preserving documented Query Loop behavior (#141)
* Fix: REST editor previews set up the edited post consistently and isolate post state and permissions between batch entries (#143)
* Fix: scoped updater dependencies recognize WordPress constants, functions, WP-CLI, and Debug Bar (#144)
* Fix: WP-CLI loads the updater with dot segments in the WordPress path and plugins symlinked from outside WordPress (#155)
* Fix: class-token previews find CSS rules for plain and escaped class names (#153)
* Fix: bundled select popups fit narrow viewports and position correctly with long labels and reduced motion (#154)
* Fix: bundled card titles, descriptions, and other shared text components load their required typography styles (#154)
* Fix: bundled controlled fields follow parent value changes and resets, including checkbox and switch form values
* Fix: number fields without explicit minimum or maximum values no longer clamp every edit to zero
* Fix: standalone toggles respond to pointer and keyboard input, and disabled collapsible triggers disable their buttons
* Fix: toolbar separators span the toolbar and follow its orientation without overflowing narrow viewports
* Fix: selected select options align with compact toolbar triggers, and menubar items use consistent popup spacing and hover styles
* Fix: field cards use an inset content surface with consistent header spacing and responsive field widths
* Performance: ordinary blocks skip hidden field initialization, and new nested repeaters receive their minimum rows before insertion without extra undo steps (#151)
* Performance: editor HTML and CSS formatters load on demand instead of in the initial bundle (#149)
* Performance: superseded single-block preview requests are aborted without clearing the current preview (#150)
* Performance: files fields prime attachment caches together instead of querying every file separately (#145)
* Performance: blocks without matching extensions skip unused attribute transformations (#146)
* Performance: editing locks and login bookkeeping no longer refresh populated choices; ignored meta keys are configurable (#147)
* Performance: profiling stops early for visitors who cannot receive its output (#148)
* Performance: per-request options load together, and ordinary frontend requests skip the editor capture transient lookup (#152)

= 7.7.5 =
* New: `bs_validate_block()` reports stored field problems without rendering or changing content, with an opt-in filter for custom resolvers (#135, #137)
* New: `wp bs blocks validate` checks stored block fields across posts and nested blocks, with table or JSON reports and failure exit codes (#135)
* Fix: generated WPML configuration declares files fields as attachment IDs, including multiple files and blocks without translatable text (#134)
* Fix: WPML Media Translation jobs include attachments from Blockstudio fields, matching extensions, and nested blocks (#136)
* Fix: PHPStan describes link fields with their actual `url` key instead of `href` (#135)
* Fix: repeaters with `min` render their initial rows and field defaults when no rows are stored, including PHP embeds, block tags, and file-backed pages (#138)

= 7.7.4 =
* New: `wp bs wpml config` generates translation configuration from registered Blockstudio fields and reports conflicting storage definitions (#122)
* New: extension `set` rules support opt-in `join` for space-separated list values without changing existing single-valued bindings (#124)
* Fix: multiple selects and checkboxes accept imported scalar and single-option values, including numeric zero inside repeaters, without losing selections (#123)
* Fix: WYSIWYG fields register Link and Underline once, respecting disabled automatic linking and link navigation (#125)
* Fix: WYSIWYG links no longer gain unwanted new-tab or nofollow attributes; explicitly configured link attributes are preserved (#130)
* Fix: repeater row controls have accessible names, expanded state, and native Enter and Space keyboard behavior (#126)
* Fix: repeater removal uses the editor confirmation dialog, preserving custom text and immediate removal with `textRemove: false` (#132)
* Fix: native selects without a stored value show no selection instead of displaying the first option (#131)
* Fix: update the isolated CommonMark and YAML libraries to include upstream security fixes (#127, #128)
* Fix: dependency builds work on PHP 8.5 with the updated PHP-Scoper development tool (#129)
* Fix: the built-in GitHub updater accepts a server-side token to avoid shared-host anonymous API rate limits (#133)

= 7.7.3 =
* Fix: early serve and the runtime cache resolve percent-encoded request paths to routes with non-ASCII characters
* Fix: blocks whose templates use `useBlockProps` or RichText keep non-ASCII text as UTF-8 instead of numeric HTML entities

= 7.7.2 =
* New: public `bs_block_fields()` and `bs_block_assets()` helpers expose registered field definitions and block assets (#115)
* New: public `bs_block_extension_fields()` exposes fields added by matching extensions, including on core and third-party blocks (#121)
* New: repeaters support `minimized` to collapse existing rows by default while opening newly added rows (#95, #114)
* New: bundled German and formal German translations work across plugin and Composer installations (#111)
* Fix: Markdown, YAML, and updater dependencies are isolated from other plugins and themes in ZIP and Composer installations
* Fix: default field-control labels can be extracted and translated (#110)
* Fix: select reset buttons show a default label for `allowReset: true` and preserve custom labels (#110)
* Fix: repeater removal confirmations use the default question for `textRemove: true` (#110)
* Fix: the Update URI header prevents unrelated WordPress.org plugins from being offered as Blockstudio updates (#113)
* Fix: repeater row preferences preserve other rows and tolerate unavailable or malformed browser storage
* Fix: links inside Blockstudio blocks no longer navigate away from the editor when clicked (#116)
* Fix: files fields accept scalar string references without crashing the editor and preserve fallback cards when removing or reordering values (#117)
* Fix: the field-patterns guide no longer recommends unsupported tabs inside repeaters (#112)
* Fix: extension documentation explains prefix wildcards for any block namespace (#118)
* Fix: the RichText render filter example uses the correct two arguments (#119)
* Fix: custom condition examples return values for editor comparisons instead of callbacks (#120)
* Fix: generated LLM documentation preserves wildcard names and asterisks in code examples
* Fix: an extension matching several target patterns is applied only once (#121)

= 7.7.1 =
* Fix: page sync skips post writes, update hooks, timestamps, and revisions when merged content and managed fields are unchanged (#104)
* Fix: page sync preserves existing draft, pending, private, and scheduled statuses and reports overwritten file-owned fields (#105)
* Fix: conflicting field IDs no longer replace WordPress-owned block attributes and are skipped with a diagnostic (#106)
* Fix: editor wrapper classes added by other filters are preserved (#107)
* Fix: Content Sync marks Page Sync body ownership, preserves existing review copies, and reports body skips or deletions (#108)
* Fix: page sync names locked and removed pages in CLI and JSON reports (#109)

= 7.7.0 =
* New: virtual routes serve complete documents without creating WordPress posts, with block assets, Tailwind, document titles, and static prerender support
* New: PHPStan validates prefix tags, aliases, mapped page elements, page layouts, and bundled UI blocks
* New: `wp bs prerender map status` and `wp bs prerender map prune` report and remove unused early-serve map entries
* New: HTTP graph builds track each page's source dependencies for targeted rebuilds
* New: `cache.namespaceGrace` controls how long retired cache namespaces remain available to cached pages
* Fix: multi-selected edits and saves preserve each block's own content, keys, metadata, and locks (#98)
* Fix: RichText and sidebar field edits work with Gutenberg undo and redo (#98)
* Fix: `InnerBlocks templateLock="false"` unlocks nested content as documented (#98)
* Fix: editor preloads receive the edited post's ID and post type (#98)
* Fix: option storage writes only supplied, changed fields on published saves (#98)
* Fix: editor block roots remain adjacent for theme sibling selectors (#102)
* Fix: inherited block context stays separate in editor preloads and render caches
* Fix: attribute or context changes during an initial render no longer leave stale previews
* Fix: editing a nested SCSS partial recompiles all dependent stylesheets (#96)
* Fix: contributor installations no longer require Font Awesome registry credentials (#103)
* Fix: installed JavaScript translations load in the editor and admin overview
* Fix: attribute controls, code popup actions, and media badges are translatable
* Fix: Blade page, pattern, and Site Template sources support `illuminate/view` 8 through 12
* Fix: PHPStan recognises the variables Blockstudio defines in block templates
* Fix: template field types survive null coalescing and `isset()` under PHPStan 2.3
* Fix: sectioning elements in file sources become group blocks that preserve their HTML element
* Fix: all extension files register when they share a target block name
* Fix: extension priority, group fields, and target lists follow the documented schema
* Fix: Markdown requests bypass prerendered HTML and responses vary on the Accept header
* Fix: page and pattern lists preserve nesting and list or item classes (#97)
* Fix: block tag and page attribute values are decoded and escaped only once
* Fix: self-closing block tags accept greater-than signs inside quoted attributes
* Fix: undeclared global HTML attributes reach the rendered block's root element
* New: `wp bs pages sync` reports stored attributes that are not rendered
* Fix: InnerBlocks, RichText, and useBlockProps attributes are not escaped twice
* Fix: block content that mentions useBlockProps is rendered unchanged
* Fix: mapped richtext paragraphs preserve inline HTML
* Fix: image-only mapped paragraphs resolve to the mapped image block
* Fix: shortcode block tags preserve their shortcode text
* Fix: prerender build identities remain stable during the first render
* Fix: early-serve map updates invalidate cached opcode data
* Fix: active cache namespaces and deployed prerender artifacts are never collected as retired
* Fix: static prerendering honours filters registered by the active theme
* Fix: valid pages whose paths contain search or preview remain eligible for prerendering
* Fix: dialog, drawer, popover, collapsible, and menu triggers expose their ARIA state on the button
* Fix: checkbox, switch, and radio labels name and toggle their controls
* Fix: breadcrumb, pagination, navigation menu, and table output use valid HTML structure
* Fix: toggle groups no longer expose unsupported orientation attributes
* Fix: password toggles expose their pressed state and have a larger click target
* New: UI inputs support autocomplete, and password inputs accept an ID and accessible label
* Fix: carousel viewports can receive keyboard focus
* Fix: spinners and skeletons respect reduced-motion preferences
* Docs: custom populate examples use the supported named-dataset filter format
* Docs: explain frontend block stylesheet order and theme overrides
* Docs: update the ACF migration guide and add guides for pages, templates, deployment, and tooling

= 7.6.14 =
* Fix: content and metadata changes refresh populated block choices without rebuilding block discovery or compiled assets, and a burst of writes such as a translation sync coalesces into one refresh per thirty seconds, adjustable with `blockstudio/cache/populate_debounce`
* Fix: runtime build locks use fixed build paths instead of accumulating a new lock file for each content change
* Fix: idle build locks left by earlier releases are removed across cache namespaces in bounded background batches starting five minutes after upgrade, abandoned cache namespaces are collected by the same batch instead of only from static prerender writes, and `wp bs cache cleanup` drains the backlog on demand
* Fix: populated choices persist on hosts without advisory file locks instead of being refreshed on every request
* Fix: internal cache pruning no longer invokes WordPress media-deletion filters and their attachment queries
* Fix: concurrent requests reuse safe last-good block metadata during slow rebuilds instead of starting duplicate builds

= 7.6.13 =
* Fix: `tailwind.output` is declared in the settings schema, so a configuration that sets it is no longer reported as an unknown setting in the admin notice while the runtime honours it
* Fix: `dev.perf` is declared in the settings schema, so enabling the performance profiler from a configuration file is no longer reported as an unknown setting

= 7.6.12 =
* Fix: editor stylesheets are prefixed by a single rewriting pass instead of a SASS compile per asset, so a cold editor build on a site with many blocks no longer exhausts modest memory limits and leaves the block editor fatally broken with nothing cached
* Fix: a cached prerendered page whose content-hashed Tailwind stylesheet is missing is re-rendered instead of served unstyled, through both the PHP cache and the Early Serve drop-in
* Fix: block attributes written at the top level, as the REST API, WP-CLI and content migrations produce them after discovering a block from the registry, are read at render instead of silently dropped in favour of the block's defaults; a value nested under `blockstudio.attributes` still wins (props @elliottmangham)

= 7.6.11 =
* Fix: graph artifact installation replaces a route's artifact document atomically when the store copy changed under the same key, keeps identical documents untouched, tolerates a store file that disappeared while the artifact copy still serves the route, and reports promoted, replaced, skipped, and kept routes through `Static_Prerender_Early_Serve::last_promotion()`

= 7.6.10 =
* New: Tailwind can emit its content-hashed runtime cache file as a reusable stylesheet with `tailwind.output: "link"`, while inline output remains the default
* Fix: runtime cache hits immediately invalidate when a required compiled asset disappears, including inside the production watch debounce window
* Fix: pre-7.6 flat runtime cache directories are atomically quarantined and removed in bounded WP-Cron batches instead of remaining on disk indefinitely
* Fix: bundled UI global CSS and JavaScript are emitted exactly once per document
* Fix: graph-mode Early Serve falls back to a matching identity-cached page when a safe route is absent from the deployed graph

= 7.6.9 =
* Fix: concurrent cold-cache requests elect one compiler per generated CSS or JavaScript output, avoiding duplicate SCSS and minification work

= 7.6.8 =
* Fix: reordered repeater rows keep RichText sub-field values attached to their rows after saving
* Fix: interactive blocks hydrate reliably in the editor when WordPress replaces the canvas body

= 7.6.7 =
* Fix: every `init*.php` file beside a `block.json` executes without replacing the block's metadata or duplicating its asset, RPC, cron, and database discovery
* Fix: themes without a `blockstudio.json` file use saved or default settings without repeated filesystem warnings
* Fix: frontend InnerBlocks rendering and nameless editor transformations avoid PHP 8.5 null-offset deprecations

= 7.6.6 =
* Fix: manifest-owned nested HTML Site Templates and Template Parts expose only their declared slug instead of also leaking WordPress's path-derived `folder/index` entry
* Fix: disabled opt-in features no longer register Tailwind, UI, Canvas, Devtools, AI context, Block Tags, Build Cache, Early Serve, or warm-queue callbacks
* Fix: disabled Static Prerender and Early Serve checks no longer leave suppressed missing-file warnings in PHP's last-error state on admin requests

= 7.6.5 =
* Fix: prerender publishes retry once and count a peer's already-published copy as success, so mass rebuilds no longer fail a whole deploy over one transient write race

= 7.6.4 =
* Fix: every cache-path stat across the tailwind, runtime, build, prerender, warm queue, canvas, and early-serve code treats files removed by concurrent cleanups as stale instead of printing warnings into responses, and the early-serve drop-in regenerates

= 7.6.3 =
* Fix: runtime cache ttl checks treat files removed by concurrent prunes as stale instead of printing stat warnings into rendered responses

= 7.6.2 =
* New: `wp bs pages sync` is the explicit deployment command for file-backed page reconciliation, with authoritative, full, and JSON output options
* Fix: ordinary frontend, admin, AJAX, REST, cron, and WP-CLI bootstrap requests never run full page discovery or reconciliation and never write managed page posts
* Fix: explicit page reconciliation inventories managed posts with one indexed meta-key lookup that bypasses multilingual `WP_Query` filters and the previous large OR-meta query
* Fix: collection post types, rewrites, and `templateFor` defaults load from compact persisted configuration instead of rescanning page source trees on ordinary requests
* Fix: page and collection helper APIs retain synced runtime metadata across requests without rediscovering source files
* Fix: unchanged explicit page reconciliation refreshes release-local runtime paths without updating managed post content
* Fix: collection child feeds, pagination, and embeds resolve before the generic child-page route
* Fix: failed page reconciliation preserves the last verified collection routes and `templateFor` defaults
* Fix: Canvas explicitly reconciles once when opened so newly added page sources appear without restoring implicit admin-request synchronization
* Change: removed `themeDefaults.syncPagesInDevelopment`; use the explicit page CLI or PHP API instead
* Change: `Pages::init()` is bootstrap-only and ignores its legacy `force` argument; use `Pages::reconcile()` or `wp bs pages sync`

= 7.6.1 =
* Fix: Retention pruning never evicts cache files the installed early-serve map references, and a `blockstudio/cache/protected_paths` filter extends that protection
* Fix: Installing an early-serve artifact promotes its documents into a dedicated artifact scope with no retention cap, so live render traffic can no longer age mapped routes out of early serving

= 7.6.0 =
* New: Bundled UI composition: footer parts for the dialog, alert dialog, and drawer, a variant on every close control, an icon-sm button size, a grow attribute on stacks, and a public trigger seam on the context menu
* New: The composition chapter documents how the UI families assemble, in the ui docs collection beside the components guide
* Fix: Selects and comboboxes mark the chosen option on the reading edge, and a select's open listbox overlays its trigger to the pixel, clamped to the viewport
* Fix: Floating popups compute fixed strategy coordinates, track the scroll underneath them, and anchor correctly inside modals; overlay focus never scrolls the page
* Fix: The combobox opens on click, typing, and arrow keys instead of bare focus, and its keyboard opened list is positioned
* Fix: Accordions render their default open panel by carrying open state on a data attribute the tag pipeline preserves
* Fix: Stacks size to content instead of wrapping and growing by default, vertical separators stretch to their row, toggles hold their label inside the pressed surface, and tooltip triggers hug their button
* Fix: blockstudio/phpstan schema discovery honours the analysed paths and excludePaths instead of scanning the working directory unconditionally
* New: Canvas inventory and document APIs answer what a project contains and render any part of it on demand
* New: `blockstudio.json` owns production behaviour, including performance profiles, static prerendering with early serving, and unified runtime caches
* New: Opt-in theme PHPStan layers, a canonical analysis command, a managed commit hook, and `phpstan.configuration` for a project's own configuration
* New: `blockstudio-agents` generates a project's `AGENTS.md` from its own configuration, structure, and selected preset, and never replaces a file it did not write
* New: The context file for coding assistants is an index of every document, its purpose, and the identifiers it owns, with the full text published alongside it
* New: Canonical block tag migration command
* New: Block template variables are typed from each block's own `block.json` during analysis
* New: `themeDefaults.titleTag` hands the document title to Blockstudio. It is off by default, so a theme keeps its own `add_theme_support( 'title-tag' )` unless it opts in
* New: `wp bs teardown` removes the cron events and static prerender state an installation owns, for setups without a plugin deactivation hook
* Fix: Unused runtime cache namespaces are collected instead of accumulating on every plugin activation and PHP or WordPress update
* Fix: Settings reads no longer hash the configuration file on every access
* Fix: Static prerendering writes no files and installs no drop-in while it is disabled
* Fix: Error responses are never cached or replayed as a success
* Fix: Signature-mode early serving computes the same key in the drop-in and in PHP
* Fix: One invalid configuration key no longer discards an entire settings group, and configuration errors reach an admin notice
* Fix: Analysis honours a project's exclusions and keeps machine paths out of its messages
* Fix: `blockstudio.json` layers over saved settings instead of replacing them, so a setting the file does not mention keeps applying. Delete any saved setting you intended a `blockstudio.json` to override
* Fix: `assets.output` chooses where compiled block assets are written. It defaults to `source`, the existing `_dist` directory beside each block; set it to `cache` to keep the block source tree clean
* Fix: `blockstudio/buffer/enabled` turns off full-page output buffering for sites that use neither Tailwind nor block assets
* Fix: An unresolved `.md` URL only returns a Blockstudio 404 inside a page collection, instead of claiming every `.md` URL on the site
* Fix: The populate cache version is only written when the build cache is enabled and a block declares a populate field, instead of on every post, term, user, and meta write

= 7.5.2 =
* Fix: `blockstudio/phpstan` expands file-backed custom field references across PHP, Twig, Blade, block tags, and inferred attribute shapes, including nested fields, ID transformations, and cycle-safe diagnostics

= 7.5.1 =
* Fix: Multiple select fields no longer emit array-to-string conversion warnings while preparing render values
* Fix: `blockstudio/phpstan` v0.1.7 recognizes fields nested inside anonymous groups across PHP, Twig, Blade, and inferred template attribute shapes

= 7.5.0 =
* New: logical discovery sources let runtimes supply a deterministic composed theme inventory across blocks, fields, pages, patterns, Site Editor templates, Canvas, assets, and Tailwind while preserving the default filesystem behavior
* New: custom field types let themes and plugins register namespaced editor controls with primitive, array, or object values, including storage schemas, repeaters, reusable custom fields, templates, and extension paths
* New: file-backed Site Editor templates and template parts can be authored with `template.json`, `part.json`, PHP/Twig/Blade/HTML sources, and normal Blockstudio block tags while preserving WordPress customization/reset behavior
* New: block islands let dynamic blocks render cache-safe placeholders first, then batch-render request-specific fragments through a signed frontend endpoint; hydrated islands get a mount event without a REST request
* New: `bs.db` schemas can use `storage: "storh"` for indexed file-per-record storage in uploads, with integer IDs preserved and a JSONC-to-Storh migration command
* Enhancement: mapped richtext paragraph blocks now receive simple `<p>` inner text through their `content` attribute without a custom parser builder
* Enhancement: `InnerBlocks` allowed-block lists now support `namespace/*`, `category:<slug>`, and `@theme` tokens in editor templates
* Enhancement: block prefix tags can compose (a project prefix resolving through a namespace prefix, e.g. `<theme-ui-input />` to `bsui/input`), and registered prefix and alias tags now render in block-template output alongside `<bs:>` and `<block>` tags
* Enhancement: nested `bs_render_block()` and `bs_block()` calls now output frontend-resolved markup inside editor previews
* Enhancement: bundled `bsui/*` inline styles now emit in the `bsui` cascade layer so theme CSS can override them without `!important`
* Enhancement: `bsui/button` now supports icon and icon position attributes, plus a variant CSS extension hook
* Enhancement: custom block builders registered through `blockstudio/block_tags/builders` now apply consistently to block tags and mapped HTML elements
* Enhancement: runtime, editor asset, and Tailwind caches now prune stale entries automatically to prevent unbounded cache growth
* Enhancement: file-backed runtime and editor caches now default to `wp-content/blockstudio/cache` and support configurable relative or absolute directories
* Enhancement: warm frontend requests now hydrate cached registrations before discovery, concurrent cold builds publish one atomic result, and Tailwind retains a site-sized cache with reusable compiler state
* Enhancement: long-lived exporters can reset request-scoped state with `Blockstudio\Batch_Render::reset()` and collect block render dependencies
* Enhancement: file-page deployments can reconcile a complete desired inventory incrementally, report created/updated/unchanged/removed work, and persist a verified source identity
* Fix: registry imports now reject unsafe remote file paths, and generated HTML attributes are escaped consistently
* Fix: Content Sync no longer prunes outside selected post types or taxonomies, blocks destructive pushes when source JSON is malformed, reports failed file writes without advancing sync state, and preserves existing target attachment meta when `media: "none"` omits it from portable files
* Fix: raw Markdown page sources now respect post visibility and password protection
* Fix: block islands now ignore unsigned request context during rendering, restore same-origin logged-in visitors, verify signatures before request attribute filters, and avoid anonymous per-user cache collisions
* Fix: Canvas sync endpoints now stay disabled when Canvas is off, and draft page hierarchies keep their parent relationships during sync
* Fix: database storage filters and user-scoped meta reads now compare typed values consistently
* Fix: field definitions changed through `blockstudio/blocks/attributes` now reach render-time option validation, including numeric and boolean option values
* Fix: custom field type REST schemas now save correctly inside repeater and array storage fields
* Fix: editor fields now handle empty conditions, checkbox toggle-all values, async option refreshes, dynamic render races, and repeater RichText/WYSIWYG state more reliably
* Fix: editor block wrappers and configured Canvas body classes now match frontend rendering
* Fix: file-backed page, pattern, and Site Editor template rendering now share the same PHP/Twig/Blade compiler path for consistent template output
* Fix: ordinary WP-CLI commands no longer discover or resync every file-backed page, and equal page fingerprints now perform zero post or postmeta writes
* Fix: Composer-bundled installs now resolve editor asset URLs through symlinked active and parent themes
* Fix: keyed file pages now preserve editor-owned Blockstudio custom field values and migrate legacy nested keys during template sync
* Fix: failed build-cache writes now return cleanly instead of repeating atomic rename warnings on hardened hosts

= 7.4.2 =
* Enhancement: collection loader `paths` can now mount external page directories under logical prefixes, with path-level metadata and collision-safe generated page names

= 7.4.1 =
* Enhancement: `assets.reset` now restores common utility-class display and position values in the editor canvas, so wrapper-level `flex`, `grid`, `absolute`, `fixed`, and `sticky` layouts match the frontend more closely
* Fix: Expanded Editor and inspector dividers now stay consistent across groups, tabs, extension panels, and Advanced panel boundaries

= 7.4.0 =
* New: file-based page collections can generate nested page hierarchies from `pages.json`, `page.json`, PHP/Twig/Blade templates, Markdown sources, and loader output
* New: Markdown page sources support standalone `index.md`, frontmatter, paired `page.json` configuration, native block sync, and optional raw Markdown output
* New: page collection layouts and helpers make it easier to build documentation-style sites with navigation, children, ordering, permalinks, and collection data
* New: collection loaders can import page definitions from trusted local sources
* New: collection post types can be registered from `pages.json`, inherit the manifest `postType`, and use clean slug-based URLs including raw Markdown routes
* New: block tag prefixes can map concise custom tags to one or more block namespaces without per-block aliases
* New: Content Sync CLI adds selected database content to Blockstudio's file-first workflow by projecting allowlisted posts, terms, relationships, and declared meta references to portable files with stable UIDs
* Enhancement: collection post type rewrites flush automatically when collection routing changes
* Enhancement: changing a collection from pages to a custom post type now migrates synced posts in place and removes duplicate old-typed posts
* Enhancement: page sync now tracks manifests, loaders, layouts, metadata, related source paths, and source files for reliable resyncs
* Enhancement: nested file-based pages now resolve parent relationships and can inherit `layout.php` templates
* Enhancement: synced page cleanup now removes generated collection pages when their source files are removed
* Enhancement: frontmatter metadata is available to frontend page helpers and layouts
* Enhancement: `bsui/select` options are now data-driven, overflow-safe, and anchor correctly after async repositioning
* Fix: `className` attributes on programmatic `core/query` and `core/comments` block tags are preserved in generated wrapper markup
* Fix: dynamic query-populated options stay fresh after posts, terms, users, or related meta change
* Fix: `populate.fetch: true` query selects now fetch live options for empty editor searches
* Fix: camelCase template component props such as `allowedFormats` and `withoutInteractiveFormatting` now reach editor components correctly
* Fix: PHPStan now recognizes fields declared inside tabs containers for template, Twig/Blade, and block tag validation
* Fix: deleting repeater rows with RichText fields now persists after saving

= 7.3.3 =
* New: file-backed build cache for Blockstudio runtime discovery and editor asset payloads, configurable via `cache.enabled`
* Enhancement: runtime cache entries now track block files, field files, asset dependencies, settings, active plugins, WordPress, PHP, and Blockstudio versions for automatic invalidation
* Enhancement: editor asset cache keys now use cached asset fingerprints and SCSS dependency metadata instead of repeatedly globbing compiled files
* Enhancement: block registration, block registry payloads, populate handling, and editor asset assembly now avoid duplicated filesystem and payload work on cache hits
* Enhancement: editor preloads now include Blockstudio blocks nested inside synced/reusable `core/block` references
* Enhancement: editor media fields now hydrate initial attachment data from Blockstudio `files` and media-enabled `attributes` fields
* Enhancement: media hydration now follows nested groups, tabs, and repeaters, including grouped field ID prefixes
* Fix: cached extension definitions now preserve populated option data needed by set templates
* Fix: cached runtime block definitions now preserve WordPress context and variation metadata on warm cache hits
* Fix: cached Blockstudio block variations remain registered in the editor
* Fix: editor asset cache entries now invalidate when disabled asset filters change
* Fix: Composer autoload bootstrap now defers until WordPress starts plugin loading to avoid early initialization in Bedrock site-level installs
* Fix: keyed file-based page blocks now preserve `__BLOCKSTUDIO_KEY` through WordPress 7.0 editor saves and keep user-edited content attributes during template sync
* Fix: link fields now persist the Open in new tab setting as `target="_blank"` with matching `opensInNewTab` data
* Fix: bundled TailwindPHP now preserves Tailwind's canonical cascade layer order so utilities override component and base layers
* Fix: preloaded editor media attachments now hydrate fields without redundant `/wp/v2/media` fallback requests
* Fix: duplicate editor media fallback requests are deduplicated across simultaneous field controls
* Fix: URL-format file fields no longer trigger impossible `/wp/v2/media` attachment lookups

= 7.3.2 =
* Fix: Tailwind CSS now compiles arbitrary selector classes that WordPress renders with encoded ampersands
* Update: bundled TailwindPHP v1.4.1 with Tailwind CSS 4.3 support

= 7.3.1 =
* Fix: legacy editor asset fallback now waits for the actual non-iframed editor before loading block assets in the admin document
* Fix: skip editor asset capture when CSS autocomplete settings are empty and avoid recursive block rendering during capture
* Fix: WYSIWYG fields inside repeaters now show the text cursor instead of the repeater drag cursor
* Docs: document guarding global editor scripts when WordPress disables the block editor iframe

= 7.3.0 =
* New: bundled UI components under the `bsui/*` namespace
* New: opt-in `ui.enabled` setting for registering the bundled UI library
* New: Expanded Editor drawer for editing Blockstudio fields outside the cramped inspector sidebar
* New: block tag aliases via `blockstudio/block_tags/tag_aliases` for custom authoring prefixes
* New: block-level `pluginDependencies` for registering blocks only when required WordPress plugins and optional version constraints are satisfied
* New: `blockEditor` policies in `blockstudio.json` for global blocks, patterns, media, category, and legacy widget behavior backed by WordPress PHP hooks
* New: `%selector%` support in block CSS and SCSS assets for targeting the scoped block wrapper class
* New: bundled `app/*` examples built with Blockstudio UI components and the Interactivity API
* New: UI component documentation and test harness for the bundled components
* Enhancement: PHP hook and settings documentation now includes generated filter references
* Fix: file-based page element mapping now runs during HTML parsing and supports attribute-aware custom container mappings
* Fix: `bs:` page tags now resolve hyphenated block namespaces correctly, such as `custom-theme/card`
* Fix: generic non-core container tags now serialize valid `innerContent` when they do not provide wrapper markup
* Fix: editor Tailwind CSS now includes class candidates from file-based page templates
* Fix: full-width reset now neutralizes Gutenberg editor block width and vertical margin rules for configured post types
* Fix: reset mode now removes WordPress iframe content/reset styles and provides clean Blockstudio hover/selection overlays
* Fix: editor preloads now preserve RichText wrapper classes for repeated blocks of the same type
* Fix: editor preloads now match blocks whose default field values are expanded by Gutenberg but omitted from saved block markup
* Fix: editor preloads now ignore registered default attributes expanded by Gutenberg before comparing render cache keys
* Fix: editor render cache now keeps editor and inserter preview renders isolated for blocks that share a client id
* Fix: `bs_get_group()` now extracts reused custom field groups by exact group prefix
* Fix: link fields with `withCreateSuggestion` now create draft pages instead of crashing the editor
* Fix: PHPStan can now scan explicit external block-library roots for validating `<bs:*>` and `<block>` tags
* Fix: PHP block templates now execute once per render instead of running a discarded preflight include
* Enhancement: local anonymous `blockstudio-perf=1` probes now emit Server-Timing headers without injecting the debug panel
* Enhancement: performance timings now include build discovery, asset processing, registration, and override phases

= 7.2.3 =
* Fix: duplicate editor asset callbacks no longer emit block editor CSS/JS twice
* Fix: frontend block assets are preserved when custom render filters replace block markup
* Fix: conditional repeater fields now show and hide correctly when custom fields are expanded inside repeaters
* Fix: group-wrapped conditional repeater fields now work inside custom fields
* Fix: custom fields now preserve idStructure, conditions, and nested expansion inside tabs, groups, repeaters, and block fields

= 7.2.2 =
* Fix: Canvas no longer stalls when editor-only WordPress data stores are unavailable during admin page init
* Fix: plugin URL generation now works on Windows installs with mixed path separators
* Fix: ES module npm subpath imports now create nested cache directories correctly
* Fix: repeater file fields now open the Media Library when used inside repeaters
* Fix: editor block assets now load when legacy API v1/v2 blocks disable the iframed editor

= 7.2.1 =
* Fix: Tailwind arbitrary length font sizes such as `text-[15px]` compile correctly in scoped builds
* Fix: Tailwind arbitrary math values preserve required spacing after minification

= 7.2.0 =
* New: admin overview under Tools > Blockstudio with registry and database browsing
* New: registry CLI and admin browser for importing blocks from hosted registries
* New: PHPStan extension for template, hook, and schema validation
* New: PHP-native `db.php`, `rpc.php`, and `cron.php` definitions
* New: global SCSS prelude hook for shared Sass setup
* Fix: nested InnerBlocks templates retain child blocks correctly
* Fix: Block Inserter previews receive the correct `$isPreview` state
* Fix: CSS minification preserves whitespace inside `calc()` and `clamp()`
* Fix: attributes fields remove null values cleanly after deletion
* Fix: classes field accepts custom class names after blur

= 7.1.2 =
* Fix: remove legacy `/files/dist` REST endpoint
* Fix: helper REST routes now use proper callable permission checks
* Fix: editor REST permission checks accept both `postId` and `post_id`
* Fix: file-based page sync no longer overwrites unrelated pages on slug collisions
* Fix: storage sync now supports fields stored inside repeater rows and nested repeaters
* Fix: repeater-descendant option and post meta storage registers as array-backed REST schema

= 7.1.1 =
* Fix: duplicate blocks of same type no longer mix attributes in the editor (#22)
* Fix: hidden blocks (WP 6.9 block visibility) now render correctly after being shown (#26)
* Fix: editor select field accepts plain string attribute values from block tags (#27)
* Fix: pseudo-components (RichText, InnerBlocks, MediaPlaceholder) resolved in custom render filter output (#21)
* Fix: storage sync recurses into tabs, groups, and repeaters (#18)
* Fix: option and post meta storage registers array settings with proper REST schema (#19)
* Fix: canvas submenu page PHP 8.4 deprecation warning (#17)
* Fix: remix icon set filenames with special characters slugified (#13)
* Enhancement: Composer autoload bootstrap for theme and plugin bundled installs
* Enhancement: E2E test suite reorganized by feature (block-tags, canvas, components, db, interactivity, pages)

= 7.1.0 =
* New: RPC via `rpc.php` with `bs.fn()` JS client, capability and method controls
* New: database layer via `db.php` with table, SQLite, post meta, and JSONC storage
* New: `Db` PHP API and `bs.db()` JS client for CRUD operations
* New: `bs_db_form()` renders field components from db.php schema definitions
* New: `userScoped` option for automatic per-user data isolation in `db.php`
* New: CSRF protection via `X-BS-Token` for public endpoints, `'open'` to bypass
* New: lifecycle hooks for DB and RPC operations
* New: WP-CLI commands (`wp bs`) for blocks, db, rpc, cron, tailwind, scss, fields, assets, settings
* New: scheduled tasks via `cron.php` with WordPress Cron integration
* New: components: non-editor blocks for programmatic rendering
* New: `<bs:namespace-slug>` HTML tags for embedding blocks anywhere
* New: `block` field type to reference another block as an attribute
* New: `html-tag` field type for HTML tag selection with presets and exclude
* New: auto-register standard WordPress blocks (create-block) in Blockstudio directories
* Enhancement: dynamic attribute references in populate arguments via `{attributes.*}` syntax
* Enhancement: per-field validation errors and custom `validate` callbacks in `db.php`
* Enhancement: `textMinimized` supports object fields via `key` with smart defaults
* Enhancement: SCSS support for code fields (`language: "scss"`)
* Enhancement: RichText and MediaPlaceholder support inside repeater fields
* Enhancement: custom field conditions now rewrite IDs when using `idStructure`
* Fix: `npm:` prefix for ES module imports now resolves correctly in production builds
* Fix: HTML parser adds null innerContent placeholders for nested blocks

= 7.1.0 =
* New: database layer with CRUD endpoints, validation, and five storage backends (table, sqlite, jsonc, meta, post_type)
* New: RPC server functions callable from the frontend via bs.fn()
* New: cron scheduled tasks defined in cron.php
* New: block tags for embedding blocks as HTML tags (<bs:> and <block> syntax)
* New: block tags work in the editor with full Interactivity API support
* New: bs.cache, bs.query, bs.mutate client APIs for data management
* New: realtime polling with hash comparison for live-updating UIs
* New: built-in performance profiler (?blockstudio-perf)
* New: components (blocks that skip the inserter)
* New: block field type for referencing other blocks as attributes
* New: html-tag field type with built-in presets
* New: WP CLI commands (wp bs)
* New: Composer install as plugin, mu-plugin, or theme-bundled
* Enhancement: in-memory render cache for self-closing block tags
* Enhancement: early return in replace_components for blocks without template tags
* Fix: PHP 8.4 strpos/str_replace deprecation warnings
* Fix: duplicate script injection from multiple output buffer flushes
* Fix: non-core block tags now preserve inner content in page sync

= 7.0.11 =
* Fix: restore $isEditor and $isPreview aliases in PHP block templates
* Fix: make TailwindPHP fully optional when tailwind/enabled is false
* Fix: only render style marker span in canvas mode to prevent layout interference
* Fix: cast include return to string before trim() for PHP 8.2+
* Refactor: unify placeholder SVGs with currentColor and refined opacities
* Fix: field docs description and help property descriptions

= 7.0.10 =
* Fix: deduplicate global assets in code-snippet directories
* Fix: support dot-notation for inline CSS files (e.g. global-style.inline.css)

= 7.0.9 =
* Fix: simplify Composer autoloader lookup

= 7.0.8 =
* Fix: resolve fatal error when installed via Composer

= 7.0.7 =
* Fix: use proper plugin icon on update screen

= 7.0.6 =
* Fix: add plugin icon to update screen

= 7.0.5 =
* Fix: test release for updater verification

= 7.0.4 =
* Fix: GitHub updater fully working with unscoped plugin-update-checker
* Fix: removed broken php-scoper prefixing of PUC library

= 7.0.3 =
* Fix: GitHub updater not initializing due to bundled Composer autoloader
* Fix: php-scoper wrongly prefixing WordPress functions and WP_Error in plugin-update-checker

= 7.0.2 =
* Fix: GitHub updater not initializing due to bundled Composer autoloader registering InstalledVersions

= 7.0.1 =
* Fix: test release for GitHub updater verification

= 7.0.0 =
* New: Blockstudio is now free and open source
* New: automatic update notifications via GitHub releases (disabled when installed via Composer)
* New: file-based pages - create WordPress pages from file templates with automatic HTML to block parsing
* New: file-based patterns - create WordPress block patterns from file templates with automatic HTML to block parsing
* New: storage feature to store field values in post meta or options
* New: Tailwind CSS v4 with server-side compilation via TailwindPHP, candidate-based caching, and CSS-first configuration
* New: Interactivity API support with editor hydration (set `interactivity: true` in blockstudio config)
* New: custom fields - reusable field definitions via file system and PHP filter
* New: SEO content analysis integration. Blockstudio block content is now visible to Yoast SEO and Rank Math editor analysis
* New: complete codebase refactor
* New: repeater default rows - pre-fill repeater fields with a `default` array of row data on block insert
* New: canvas view with live mode, focus mode, blocks view, and SSE-based instant file change detection
* New: code field popout option to open editor in separate window
* New: devtools grabber for copying block template paths on the frontend (hold Cmd+C)
* New: assets/reset setting to remove WordPress core block styles on the frontend and in the editor
* New: blockEditor/enhance setting to opt into Blockstudio editor hover and selection affordances
* Enhancement: blockEditor/enhance now waits for preloaded React blocks before revealing the editor canvas
* Enhancement: apiVersion 3 support. Blocks now render correctly in the iframed editor (site editor, responsive previews)
* Enhancement: all PHP hooks now use snake_case naming (old camelCase names still supported)
* Enhancement: compiled Tailwind CSS now injected into the block editor alongside the CDN
* Enhancement: repeater `min` now generates rows with field-level defaults on both frontend and editor
* Enhancement: field switch is now off by default and uses a visible eye icon with disabled overlay
* Enhancement: dot notation for asset file suffixes (*.inline.css, *.editor.css, etc.). Dash notation still supported
* Enhancement: AI context file rebuilt as a static build from documentation and schemas (~48k tokens)
* Enhancement: Tailwind CSS compilation filters out numeric candidates to prevent TailwindPHP crashes
* Fix: undo no longer triggers API calls or spinners on any blocks (render cache persists across remounts)
* Fix: field changes no longer create individual undo checkpoints, preventing full block reload on undo
* Fix: block preloading now uses index-based matching instead of hash-based, fixing cache misses from custom field defaults
* Fix: context changes on mount no longer trigger unnecessary refetches
* Fix: code field undo/redo now works independently without triggering Gutenberg undo
* Fix: bs_render_block() no longer triggers a warning from WP_Block_Supports when using useBlockProps
* Fix: conditional fields not respecting default values on first load
* Fix: dollar signs stripped from <RichText /> content on frontend
* Fix: populate feature now works with taxonomies registered by other plugins
* Fix: optionsPopulate null error in WPML contexts
* Fix: JavaScript syntax highlighting now works without requiring script tags
* Deprecation: Admin Area removed
* Deprecation: Code Editor removed
* Deprecation: License Key removed
* Deprecation: Block library removed. The built-in element blocks (Gallery, Slider, Image Comparison, Code, Icon) are no longer included

= 6.0.2 (18.08.2025) =
* Enhancement: also preload blocks inside site editor
* Enhancement: better Twig error messages
* Fix: Twig paths error
* Fix: long loading times in site editor
* Fix: single block.json resulting in error in editor

= 6.0.1 (11.06.2025) =
* Fix: set required PHP header in plugin file
* New: add 'description' for fields

= 6.0.0 (12.05.2025) =
* Breaking: built-in modules rendering templates are now PHP files
* Breaking: don't include Timber
* Breaking: new context engine
* Breaking: scope matthiasmullie/minify
* Breaking: scope scssphp/scssphp
* Breaking: set minimum PHP version to 8.2
* Breaking: update Tailwind to version 4
* Breaking: update scssphp/scssphp to 2.0
* Enhancement: Improve plugin initialization to prevent conflicts when loaded multiple times
* Enhancement: minor UI fixes
* Enhancement: reduce zipped plugin file by 25%
* Enhancement: remove regex hacks to fix scssphp 1.x behaviour
* Enhancement: update all @wordpress package dependencies
* Fix: CSS files not imported in JS files when not ending in a semicolon
* Fix: child blocks not always updating on context changes
* Fix: truncate path properly in header
* New: Blade support
* New: contextual llm.txt generation for use with AI code tools
* New: no-fetch block preloading for blocks without extensions

= 5.6.15 (19.03.2025) =
* Enhancement: don't emit block/rendered event when loading is disabled
* Enhancement: emit block/loaded event when loading is disabled and block is clicked
* Fix: Remix icons not available/working
* Fix: rendering template resetting to old values

= 5.6.14 (22.01.2025) =
* Fix: minify JS bundles

= 5.6.13 (22.01.2025) =
* Enhancement: updated batch load engine
* Fix: 'false' displaying at end of preview
* Fix: 'false' not working inside conditions in edge cases
* Fix: more deprecation notices

= 5.6.12 (13.01.2025) =
* Fix: Tailwind only enabled/disabled in editor after reloading
* Fix: Tailwind only working in editor when "formatOnSave" was enabled
* Fix: Tailwind potentially not compiling styles on some hosts (switched to WP_Filesystem)
* Fix: checkbox/multiple select values not sorting correctly when populating with custom function
* Fix: trim() deprecation notice

= 5.6.11 (18.11.2024) =
* Fix: data attributes not applying when setting them via extensions
* Fix: save button not unlocking when typing inside RichText for the first time
* Fix: use .scss files for Blockstudio library

= 5.6.10 (12.11.2024) =
* Fix: anchor not saving
* Fix: undefined array key field error

= 5.6.9 (08.11.2024) =
* Enhancement: exporting single files will now download them instead of creating a zip
* Fix: defaults not being applied on extended attributes when adding them as template in InnerBlocks
* Fix: save button not unlocking when typing inside RichText for the first time
* New: 'blockstudio/assets/enable' filter to enable/disable processing and enqueuing of assets

= 5.6.8 (01.11.2024) =
* Fix: files can't be saved if they only contain PHP without closing bracket

= 5.6.7 (31.10.2024) =
* Fix: RichText not working properly when post is a draft
* Fix: don't register Tailwind store twice

= 5.6.6 (19.10.2024) =
* Enhancement: add search icon to file list search
* Fix: console error when using extensions
* Fix: id missing when using extensions

= 5.6.5 (05.10.2024)
* Enhancement: load all blocks initially in a single fetch call
* Fix: :root being prefixed with .editor-styles-wrapper in editor styles
* Fix: CSS not autocompleting anymore in code field
* Fix: block crashing when removing attribute in extensions

= 5.6.4 (25.08.2024) =
* Fix: RichText attributes not parsing correctly

= 5.6.3 (22.08.2024) =
* Fix: anchor not working in supports
* Fix: classname not working in supports

= 5.6.2 (21.08.2024) =
* Fix: RichText values resetting when block is being removed

= 5.6.1 (20.08.2024) =
* Fix: Remove Blade

= 5.6.0 (20.08.2024) =
* Breaking: deprecate Builder elements
* Breaking: deprecate preloader
* Enhancement: extensions can be now set on any attribute
* New: 'blockstudio/assets/process/css/content' filter to adjust CSS assets before compile steps
* New: 'blockstudio/assets/process/js/content' filter to adjust JS content before compile steps
* New: ability to sort Extensions
* New: attributes field
* New: automatic template insertion for attributes in editor
* New: classes field
* New: setting to add stylesheets whose CSS classes should be available for choice in the class field
* New: setting to add stylesheets whose CSS variables should be available for autocompletion in the code field

= 5.5.9 (07.08.2024) =
* Fix: editor rendering blocking when using a lot of extensions
* Fix: replace mb_convert_encoding function

= 5.5.8 (30.07.2024) =
* Fix: MediaPlaceholder not working when inside an element with useBlockProps
* Fix: resolved an issue where the spread operator (...) was incorrectly used to unpack associative arrays (better PHP 8 compatibility)

= 5.5.7 (21.07.2024) =
* Enhancement: mark setAttribute calls for defaults as not persistent
* Enhancement: update defaults handling, prevent synced patterns crashing
* Fix: certain labels not being truncated in editor
* Fix: minimized repeater rows not populating default values if inserted again
* Fix: move assets enqueuing to wp_enqueue_scripts hook
* Fix: prevent attributes setting multiple times even if they are the same

= 5.5.6 (08.07.2024) =
* Fix: extension styles not being applied correctly when applying other core styles
* Fix: extension styles not being applied when site editor is iframed
* Fix: Tailwind styles potentially not being generated on some hosts

= 5.5.5 (13.06.2024) =
* Fix: Blocks potentially registering multiple times
* Fix: allow wildcards in arrays when using extensions

= 5.5.4 (08.06.2024) =
* Fix: context not working correctly
* Fix: useBlockProps not passing block classes

= 5.5.3 (04.06.2024) =
* Enhancement: better preflight (Builder)
* Fix: Update Timber to 1.24.1
* Fix: code field asset mode not working correctly inside repeater
* Fix: prevent media files from being fetched multiple times when using files field
* New: 'index' & 'indexTotal' in $block variable to check count of blocks
* New: Element block (Builder)
* New: custom tags (Builder)
* New: paste structures (Builder)
* New: populate for 'color' and 'gradient' fields (custom & function only)
* New: possibility to add custom Tailwind classes
* New: use link or media as attribute values (Builder)

= 5.5.2 (15.05.2024) =
* Fix: 'initialOpen' attribute not working for group field
* Fix: code field assets mode not working inside the site editor

= 5.5.1 (14.05.2024) =
* Fix: code field assets mode not working when the block editor is inside iframe
* Fix: scope %selector% code field styles to root container
* New: Builder elements
* New: possibility to load block by clicking when loading is disabled

= 5.5.0 (13.05.2024) =
* Enhancement: better error handling for code field
* Enhancement: updated settings screen for better UX
* Fix: multiple semicolons potentially rendering when using extensions
* Fix: path inside global assets ids
* New: 'asset' attribute for code field
* New: 'mode' attribute for WYSIWYG field (visual, code or both)
* New: Ability to disable loading of blocks in Block Editor
* New: Tailwind support
* New: admin only assets
* New: block editor only assets
* New: dynamic %selector% support in code field

= 5.4.8 (05.05.2024) =
* Fix: blocks can't be selected at first in the editor when using useBlockProps
* New: experimental preload mode to load blocks without fetching when possible on the first load

= 5.4.7 (13.04.2024) =
* Fix: plugin version

= 5.4.6 (13.04.2024) =
* Fix: Variations not showing up since 5.5
* New: 'allowReset' property to reset select field to default value
* New: 'bs_attributes' function to get block attributes without echoing
* New: 'bs_variables' function to get block variables without echoing

= 5.4.5 (19.03.2024) =
* Fix: PHP 8.3 compatibility
* Fix: deleting extension in editor would delete all other files
* New: 'blockstudio/blocks/components/useblockprops/render' filter

= 5.4.4 (02.03.2024) =
* Fix: defaults not working correctly when setting it for extensions inside InnerBlocks templates

= 5.4.3 (29.02.2024) =
* Enhancement: don't render style and class tags if values are empty
* Enhancement: use custom block renderer inside Gutenberg, fixes loading issues caused by other plugins
* Fix: Blocks not loading after being renamed in Gutenberg
* Fix: defaults not working correctly when setting it for extensions inside InnerBlocks templates
* New: blockstudio/namespace/my-block/rendered JS event

= 5.4.2 (20.02.2024) =
* Fix: array values behaving correctly in extensions
* Fix: resize panel showing when preview button is off
* New: 'group' option to define position of block extensions

= 5.4.1 (19.02.2024) =
* Fix: PHP 8.2 error

= 5.4.0 (19.02.2024) =
* Enhancement: tabs can now be nested
* Fix: RichText losing state and resetting to previous value when using CMD + A and Backspace
* Fix: attribute values being overwritten when using RichText
* Fix: editor not changing tab after renaming file
* Fix: fatal error when populating non-existing taxonomy
* Fix: init.php saving returning error inside editor in edge cases
* Fix: resize panel showing in Editor when editing blocks from Gutenberg
* New: JS event for tab changes
* New: block extensions
* New: code field

= 5.3.2 (01.02.2024) =
* Enhancement: calculations in clamp don't have to be unquoted anymore when using SCSS
* Enhancement: don't include test files
* Enhancement: don't log PHP errors when using editor
* Enhancement: scoped styles will now be precompiled as files
* Enhancement: use SCSSPHP for prefixing CSS
* Fix: color field rendering object when using HTML utility helper
* Fix: don't show _dist folder in root folders inside editor file view
* Fix: various PHP notices

= 5.3.1 (10.01.2024) =
* Fix: file_get_content calls on folders

= 5.3.0 (07.01.2024) =
* Enhancement: better accessibility for drag and drop components
* Enhancement: files field can now be reordered using arrow keys
* Enhancement: repeater rows can now be reordered using arrow keys
* Enhancement: select with multiple can now be reordered using arrow keys
* Fix: styles being overridden in Group field
* New: MediaPlaceholder component
* New: Message field
* New: Overrides
* New: Unit field
* New: possibility to fetch options from an external API/URL in select field

= 5.2.21 (20.12.2023) =
* Fix: new CSS units compiling incorrectly in editor
* Fix: refreshOn 'save' not triggering
* Fix: refreshOn 'save' not working when nested inside other blocks

= 5.2.20 (19.12.2023) =
* Enhancement: ability to resize code/preview panes in editor
* Enhancement: block IDs not unique on frontend
* Enhancement: exported .zip file name will now include block names
* Fix: 'innerBlocks' defined in 'example' block.json not rendering inside block preview
* Fix: arrays and objects not rendering values when using the bs_render_attributes function
* Fix: exported nested folders adding full file paths in .zip
* New: 'blockstudio/assets/process/scss/importPaths' filter to add custom import paths
* New: 'blockstudio/render' filter to adjust final page output
* New: 'blockstudio/render/footer' filter to adjust footer output
* New: 'blockstudio/render/head' filter to adjust head output

= 5.2.19 (08.12.2023) =
* Enhancement: allow PHP autocompletions on multiple lines
* Enhancement: load CSS from NPM in header before block assets
* Fix: blocks not loading in editor when using context and not specifying parent
* Fix: same autocompletions in editor showing multiple times

= 5.2.18 (28.11.2023) =
* Fix: PHP 8.2 deprecation notices
* Fix: editor failing to load in edge cases

= 5.2.17 (23.11.2023) =
* Fix: select field not working correctly when using fetch and multiple together

= 5.2.16 (13.11.2023) =
* Enhancement: add current file name as placeholder to text input when renaming file/folder
* Fix: CSS files imported inside .js files not enqueuing in editor
* Fix: allow right-clicking currently active file in file list
* Fix: don't allow spaces in asset IDs
* Fix: old data persisting in editor after deleting block and creating new block with the same name
* Fix: rename modal not closing after renaming file/folder in edge cases
* Fix: save modal appearing after deleting block and trying to close editor

= 5.2.15 (09.11.2023) =
* Fix: race condition when inserting blocks with defaults inside InnerBlocks
* Fix: repeater element disappearing from the screen when dragging

= 5.2.14 (08.11.2023) =
* Enhancement: allow setting attributes in block.json
* Fix: assets not prefixing correctly

= 5.2.13 (06.11.2023)
* Fix: version

= 5.2.12 (06.11.2023) =
* Enhancement: allow field label and help text to be translated
* Enhancement: recompile SCSS files when imports have changed
* Enhancement: use 'str_starts_with' and 'str_ends_with' functions when available
* Fix: .scss not compiling correctly when using the Editor in Gutenberg
* Fix: Blocks failing to load in Gutenberg when using 'useBlockProps' on self-closing HTML elements
* Fix: Blocks failing to load in Gutenberg when using inline styles on RichText, InnerBlocks or elements marked with 'useBlockProps'
* Fix: additional element attributes missing in Gutenberg when using 'useBlockProps'
* Fix: compiled assets unnecessary being deleted and recompiled when saving block in Editor
* Fix: defaults not working for WYSIWYG field
* Fix: fatal error on Windows
* Fix: match self-closing InnerBlocks without spaces
* Fix: remove 'sabberworm/php-css-parser' dependency and replace with custom CSS prefixer
* New: import CSS files from NPM packages

= 5.2.11 (21.10.2023) =
* Fix: Settings class initializing too late for plugins
* Fix: potential stale data after renaming file in editor
* New: 'blockstudio/init/before' hook

= 5.2.10 (19.10.2023) =
* Enhancement: automatically clean up old processed assets and unused ES modules from _dist folder
* Enhancement: don't enqueue assets if they are empty
* Fix: compiled .css file not enqueueing correctly when using .scss extension
* Fix: don't return fatal error if SCSS compiling fails
* Fix: npm packages with @ in package name not being fetched correctly
* Fix: settings explicitly set to 'false' with filter not disabled in admin
* New: relative @imports when using SCSS
* New: setting to disable .scss file processing

= 5.2.9 (16.10.2023) =
* Enhancement: add block data to render filters
* Enhancement: allow multiple init.php files
* Enhancement: use Blockstudio events to initialise blocks in Gutenberg
* Fix: InnerBlocks initially not rendering correctly in editor when classes are set on element
* Fix: init.php files not saving in editor when missing ending brackets
* Fix: prevent NPM package preview fetching if no package name or version exists
* Fix: renderAppender behaving incorrectly when only one block is allowed in InnerBlocks
* New: 'blockstudio/settings/path' filter to change the path of the blockstudio.json file
* New: .scss file support

= 5.2.8 (03.10.2023) =
* Enhancement: assets can now be added and deleted in editor when used inside Gutenberg
* Enhancement: better UX for array based settings in admin area
* Enhancement: better security for all file operations in editor
* Enhancement: block assets in editor preview will now update accordingly when changed in settings or block.json
* Enhancement: cache assets fetching in editor
* Enhancement: close edit panel by default
* Enhancement: don't render editor-only assets in editor
* Enhancement: enqueued inline assets can be added to editor
* Enhancement: filter out 'richtext' types in editor preview
* Enhancement: load editor assets last
* Enhancement: show error message in editor preview if block template file has an error
* Enhancement: tabs can be selected by pressing enter or space when focused
* Enhancement: use $wp_filesystem for all file operations in editor
* Fix: admin styles leaking into editor
* Fix: editor/markup setting not showing in settings
* Fix: file name in tab not changing after renaming file
* Fix: frontend assets were not able to be added to editor
* Fix: settings values jumping back to previous value after changing tabs in editor
* Fix: short content width for 'New block' modal
* New: 'blockstudio/blocks/components/innerblocks/render' filter to adjust final InnerBlocks output
* New: 'blockstudio/blocks/components/richtext/render' filter to adjust final RichText output
* New: 'blockstudio/blocks/render' filter to adjust final block output
* New: possibility to add InnerBlocks data in editor

= 5.2.7 (18.09.2023) =
* Enhancement: anchor will now be added to element marked with useBlockProps if set
* Fix: anchor wasn't saving correctly
* Fix: context IDs and post type not working correctly
* Fix: endless loop inside editor when using blocks inside synced patterns

= 5.2.6 (05.09.2023) =
* Fix: prefixed styles not working in editor for nested styles

= 5.2.5 (03.09.2023) =
* Fix: wrong demo URL

= 5.2.4 (03.09.2023) =
* Enhancement: don't show spinner when editing attributes of the same block
* Enhancement: navigate file browser with arrow keys
* Fix: editor values not resetting correctly when switching blocks
* Fix: preview not working for .twig files
* New: open block in demo environment

= 5.2.3 (01.09.2023) =
* Fix: update error in edge cases

= 5.2.2 (31.08.2023)
* Fix: settings fields which allow multiple values were always disabled

= 5.2.1 (31.08.2023) =
* Fix: error when activating plugin on a fresh site

= 5.2.0 (31.08.2023) =
* Enhancement: assets registered with wp_enqueue_scripts, admin_enqueue_scripts or enqueue_block_editor_assets can now be added to the edtior
* Enhancement: attribute preview in editor will now display default values
* Enhancement: attribute preview in editor will now display populated data
* Enhancement: autocomplete CSS classes in editor for included assets and block files
* Enhancement: console will now display logs depending on the server action it does (create, delete etc.)
* Enhancement: export now allows exporting whole folders instead of just a single block
* Enhancement: import now allows importing whole folders instead of just a single block
* Enhancement: mimic add_editor_style behaviour by prefixing classes with .editor-styles-wrapper inside Gutenberg
* Enhancement: process SCSS and JS on the server
* Enhancement: remove esbuild dependency (-11mb)
* Enhancement: show full paths in editor console
* Enhancement: speed up editor loading by 90%
* Enhancement: zip files for export on the server
* Fix: blocks crashing in widgets since 6.3
* Fix: conditional logic not working correctly sometimes in groups and tabs
* Fix: don't remove 'placeholder' attribute from input and textarea elements
* Fix: editor block assets not working correctly
* Fix: files field only loading 10 files at once
* Fix: files field removing all files when deleting one that has not loaded yet
* Fix: files returning false for non images when 'returnFormat' is set to 'url'
* Fix: scoped class not working correctly in editor
* New: Settings API
* New: ability to edit blocks from Gutenberg
* New: ability to rename files in editor
* New: show NPM package information on hover in editor when using 'blockstudio/{package}@{version}' convention

= 5.1.2 (15.08.2023) =
* Fix: all files being removed when removing a single file

= 5.1.1 (07.08.2023) =
* Fix: attribute preview not changing when switching blocks
* Fix: attribute preview potentially crashing in editor
* Fix: make tested up to 6.3.0

= 5.1.0 (07.08.2023) =
* Enhancement: 'allowNull' will be used as input placeholder when using select and 'stylisedUi'
* Enhancement: add data-id to field elements
* Enhancement: options populated with function will automatically choose value and label keys if available and returnFormat not set
* Enhancement: repeater rows are not indexed
* Enhancement: use current WordPress admin theme color for all highlights in editor
* Enhancement: when populating options from a query, the default value will now correctly add the appropriate object to the options
* Fix: Checkbox field not sorting correctly when return format set to 'label'
* Fix: potential fatal error from revisions when option is not available anymore
* New: change InnerBlocks template using Select or Radio field
* New: fetch attribute for Select field
* New: multiple attribute for Select field
* New: support for Transforms API
* New: {index} can now be used to get the index for repeater rows when minimized

= 5.0.7 (24.07.2023) =
* Enhancement: fetch modules in parallel
* Enhancement: reduce zipped file size by 50%
* Enhancement: use transients for icons
* Fix: editor potentially failing to fetch more than 3 modules
* Fix: properly concatenate values for Repeater textMinimized object
* New: fallback attribute for fields
* New: hidden attribute for fields
* New: support for Variations API

= 5.0.6 (18.07.2023) =
* Enhancement: assets will not enqueue if block template returns nothing
* Fix: editor only fetching modules of changed files when updating block
* Fix: use UTF-8 encoding for RichText content

= 5.0.5 (29.06.2023) =
* Fix: blockstudio/editor/users/roles filter not working for REST requests
* Fix: loading animation not showing when .json file has been changed

= 5.0.4 (28.06.2023) =
* Fix: rename class files to lowercase due to update bug

= 5.0.2 (27.06.2023) =
* Fix: add __internalWidgetId to attributes so blocks don't crash in widget block editor
* Fix: editor content blank when Gutenberg plugin is active

= 5.0.1 (27.06.2023) =
* Fix: set tested up to 6.2.2

= 5.0.0 (27.06.2023) =
* Breaking: $c variable is now an alias to $context in all block templates
* Breaking: remove legacy ACF and MB integrations
* Enhancement: add alert dialog when deleting repeater row
* Enhancement: add loading screen in editor
* Enhancement: better error handling in editor
* Enhancement: don't register styles if blockstudio/assets filter disables enqueueing
* Enhancement: editor will now create new blocks in the selected folder
* Enhancement: move license page to admin dashboard
* Enhancement: send single request when processing SCSS in editor
* Enhancement: show folders first in editor
* Enhancement: update all included icon packs
* Enhancement: use CSS grid for Gutenberg sidebar layouts
* Fix: ES modules potentially not parsing correctly in editor
* Fix: InnerBlocks and RichText not working inside a div with useBlockProps
* Fix: RichText not working when InnerBlocks present in block
* Fix: assets not loading inside customizer
* Fix: autocompletions showing duplicate entries in editor
* Fix: blocks crashing in widgets block editor
* Fix: content resetting in editor when cutting content and switching tabs
* Fix: context not working in Twig templates
* Fix: correct editor permission when using editor/users/roles filter
* Fix: don't render component specific attributes on frontend
* Fix: editor assets not loading correctly
* Fix: icon field persisting icon value when empty after deleting repeater row
* Fix: potential preview errors in editor when code value is empty
* New: Tabs field
* New: UI routing in admin dashboard
* New: ability to add custom styles and class to Group field
* New: ability to add global assets to blocks
* New: ability to add init.php files to blocks
* New: ability to add unlimited assets to blocks
* New: ability to disable toggling fields
* New: ability to duplicate repeater rows
* New: ability to populate options from a function
* New: ability to render Radio field as button group
* New: blockstudio/init hook
* New: support for all file types and unlimited files in the editor
* New: text align in WYSIWYG field
* New: updated admin dashboard

= 4.2.0 =
* Enhancement: add file size to attributes
* Enhancement: apiVersion set by default
* Enhancement: save button will turn red if block contains an error and can't be saved
* New: RichText
* New: catch-all JS event when attribute has changed
* New: catch-all JS event when block is loaded
* New: filter to activate editor for user roles
* New: helper function to render block attributes as CSS variables in HTML
* New: helper function to render block attributes as data attributes in HTML
* New: possibility to add field value as minimized repeater value
* New: renderAppender prop for InnerBlocks

= 4.1.12 =
* Fix: replace intval with floatval for number and range fields

= 4.1.11 =
* Fix: $ sign misbehaving inside InnerBlocks
* Fix: 0 as default not working in number and range field
* Fix: 0 not working when set as condition value
* Fix: error when using nested useBlockProps inside innerBlocks

= 4.1.10 =
* Fix: context not working correctly in 6.2

= 4.1.9 =
* Fix: $id variable echoing automatically inside templates
* Fix: license activation not working correctly
* Fix: saved file size not showing in editor
* New: add unique block id to $block variable

= 4.1.8 =
* Fix: blocks sometimes sending two requests during first render
* Fix: color and gradient field defaults not working correctly
* Fix: color palettes not showing in repeater
* Fix: defaults not working when set as 'false'
* Fix: defaults not setting for deeply nested repeaters
* Fix: error when changing image size of files field inside repeater
* Fix: fatal error when using empty options
* Fix: overflowing labels
* Fix: unset button (in color and gradient field) crashing block when pressed inside a repeater

= 4.1.7 =
* Enhancement: Don't allow saving block if block.json in editor is not valid JSON or 'blockstudio' key is missing
* Enhancement: add default functionality for all field types
* Fix: attribute preview crashing if using populate options
* Fix: blocks without assets can't be exported
* Fix: defaults not working correctly in token field
* Fix: editor UI bugs when console is open
* Fix: fields preview having no background color in editor
* Fix: icon field not setting selections correctly
* Fix: potential critical error when using token field
* Fix: prevent double requests when initially rendering block in Gutenberg
* Fix: repeater reordering not working correctly in nested repeaters
* New: 'element' returnFormat for icon field
* New: 'url' returnFormat for files field
* New: JS events for handling attribute changes in Gutenberg
* New: JS events for handling blocks in Gutenberg
* New: ability to add help tooltips to labels
* New: ability to export blocks when right-clicking folder
* New: ability to remove files field in sidebar
* New: add SVG element to icon array
* New: refresh blocks after saving post using new 'refreshOn' option

= 4.1.6 =
* Fix: defaults not being applied when sidebar is not open
* Fix: defaults not working on single fields if repeater is present in block

= 4.1.5 =
* Enhancement: don't allow dragging repeaters if only one element
* Fix: 'disabled' attribute being dropped during option value transformation
* Fix: assets not rendering when using useBlockProps
* Fix: fields with options misbehaving inside repeaters
* Fix: fields with options misbehaving when using numbers as strings
* Fix: files field not disabling fields correctly and misbehaving when being reordered
* Fix: files field returning single object instead of array when 'multiple' is true
* Fix: potential fatal error if populated data didn't match field structure
* Fix: potential fatal error when attributes key is empty in group or repeater field
* Fix: prevent adding of repeaters if less than min value
* Fix: repeater data not being correctly initialised if defaults were set
* Fix: repeater fields not transforming values correctly
* Fix: useBlockProps misfunctioning in various scenarios
* New: 'allowNull' attribute for option fields

= 4.1.4 =
* Enhancement: don't crash block if InnerBlocks attributes parsing fails
* Fix: InnerBlocks only applying one class in frontend
* Fix: autocomplete functions not working in editor
* Fix: don't render InnerBlocks attributes in frontend
* Fix: editor console background bug
* New: filter to remove InnerBlocks wrapper on the frontend
* New: use a template element as outer Gutenberg wrapper (useBlockProps)

= 4.1.3 =
* Fix: editor crashing

= 4.1.2 =
* Fix: blocks rendering an extra div in editor if they don't contain InnerBlocks
* New: editor console

= 4.1.1 =
* Fix: modules would be deleted if non .js files would be saved in editor

= 4.1.0 =
* Enhancement: don't show empty instances when searching in editor
* Enhancement: make search in editor more performant
* Fix: PHP errors in Site Editor
* Fix: activating new plugin created from editor would fail in same cases
* Fix: block attributes ending up in wrong variable
* Fix: editor ending up in wrong block after deleting asset
* Fix: editor error when deleting file
* Fix: miscellaneous editor bugs
* Fix: more complex ES modules will now correctly build in the editor
* New: add possibility to open list context menu on click
* New: conditional logic for blocks
* New: context post ID attribute that changes if in query block
* New: context post type attribute that changes if in query block
* New: possibility to import/export blocks from editor
* New: possibility to set license key from PHP
* New: preview of block attributes in editor

= 4.0.4 =
* Fix: version

= 4.0.3 =
* Enhancement: add snackbar notifications after editor file actions
* Enhancement: enter button will now trigger primary modal actions in editor
* Enhancement: focus first input on modal mount
* Enhancement: updated Editor UI
* Fix: align admin menu icon when folded
* Fix: files not being sorted alphabetically in editor
* Fix: show correct files when deleting block in editor
* New: API to filter block attributes in editor and on frontend
* New: add ability to add new plugin instances from editor
* New: context menu for file list in editor

= 4.0.2 =
* Fix: don't use Regex to parse InnerBlocks attributes

= 4.0.1 =
* Enhancement: make plugin size smaller
* Fix: 'template' prop not working in InnerBlocks
* Fix: add 'templateLock' to InnerBlocks props
* New: block context support

= 4.0.0 =
* Enhancement: no more unnecessary block wrappers in editor
* Enhancement: use custom block renderer in editor
* New: InnerBlocks
* New: minimizable repeater rows
* New: post ID variable to be used inside block templates

= 3.2.3 =
* Enhancement: add class to blockList element
* Enhancement: apply display: 'contents' to all wrapper block divs
* Fix: /icons endpoint having wrong permissions
* Fix: pass correct props to Date field
* Fix: prevent WYSIWYG resetting all other repeater fields
* Fix: wrong dependencies being loaded for blocks Javascript

= 3.2.2 =
* Fix: conditions not working on option fields (select, radio etc.)
* Fix: conditions not working on repeater fields
* New: 'context' option for repeater conditions to target outer field ids

= 3.2.1 =
* Fix: remove old Icons implementation
* Fix: remove undefined bug if group field has no id

= 3.2.0 =
* Enhancement: add icon preview for icon field
* Enhancement: more performant icon caching
* Fix: examples in editor not correctly respecting returnFormat
* New: 'repeater' field type
* New: 'wysiwyg' field type

= 3.1.0 =
* Enhancement: UI tweaks when using editor on mobile
* Enhancement: also use prettier for JSON files in editor
* Enhancement: better loading state when blocks are being inserted in editor
* Enhancement: group field type can just be visual now and not change ID structure of inner fields
* Fix: color field not working correctly when using custom colors
* Fix: correctly enqueue compiled assets in the block preview
* Fix: correctly output block and attribute variables in template files
* Fix: example data not being correctly applied to preview
* New: 'blockstudio/blocks/meta' filter to adjust block metadata before registering
* New: 'icon' field type with 25.000+ included icons
* New: 'min' and 'max' properties for 'files' field type
* New: 'size' property for files
* New: ability to set custom SVG icon via block.json
* New: add $isEditor variable to block templates to check if block environment is editor
* New: add $isPreview variable to block templates to check if block environment is block inserter preview
* New: block library (Gallery, Slider, Image Comparison, Code, Icon)
* New: conditional logic for attributes
* New: include Timber with Plugin

= 3.0.11 =
* Enhancement: better autocompletion for PHP functions in editor
* Enhancement: delete old ES module versions on save block
* Enhancement: prepare plugin for element library
* Enhancement: return better data for files field
* Enhancement: set default returnFormat for files field to object
* Fix: don't show folder option in editor for native blocks
* Fix: exit editor modal not functioning correctly when block has been edited
* New: possibility to add example images to files field when working inside the editor

= 3.0.10 =
* New: bs_block function
* New: ability to add content slots to block render function
* Enhancement: remove border from calendar field in editor
* Enhancement: use dependency array created by wp-scripts when enqueuing editor and blocks scripts

= 3.0.9 =
* Enhancement: automatically focus editor when changing file
* Fix: block not saving due wrong type cast
* Fix: don't break blocks in editor if block has no attributes
* Fix: don't change to different block if deleting last asset in a native block
* Fix: don't create '_dist' folder if no assets are being saved
* Fix: don't leak blockstudio key into attributes
* New: ES modules

= 3.0.8 =
* Enhancement: add condition to Blocks plugin to check if Blockstudio is active
* Enhancement: move 'saveOnFormat' to settings panel
* Enhancement: open save modal before navigating to another block on unsaved changes
* Enhancement: prevent pointer events while block is saving
* Enhancement: reduce editor console warnings by adding editor minimaps
* Enhancement: replace loading spinners with 'isBusy' button
* Enhancement: sort tabs like they appear in file browser
* Enhancement: use srcdoc for editor iframe
* Fix: PHP autocompletion appearing in non PHP areas
* Fix: editor theme not applying
* New: Dracula editor theme
* New: ability to compile JS
* New: ability to compile SCSS
* New: ability to define plugin folder name when creating new instance in editor
* New: settings panel

= 3.0.7 =
* Enhancement: enable folder structure strokes for Safari 16+
* Enhancement: option to hide block inserters when in code editor
* Enhancement: show all files in file browser
* Fix: 'opensInNewTab' property for link field always returning false
* Fix: add block button not showing on nested blocks
* Fix: code editor not resizing properly when changing toolbar settings
* New: block search when in code editor
* New: option to format on save

= 3.0.6 =
* Enhancement: add cache busting to assets

= 3.0.5 =
* Enhancement: add all available PHP functions to auto complete in editor
* Enhancement: don't make error messages for wrong code dismissible in editor
* Enhancement: format .js and .css files with Prettier in editor
* Enhancement: reduce update time in editor to 500ms
* New: format button in toolbar

= 3.0.4 =
* Fix: PHP error if attribute id has changed
* Enhancement: allow simple array for 'options' attribute
* New: ability to populate toggle, select, radio with custom data
* New: 'default' attribute for text, textarea, number, range, toggle, select, radio, checkbox

= 3.0.3 =
* Enhancement: prevent special characters and spaces when creating new blocks via the editor
* Fix: block names parsing falsely when using folder blocks
* Fix: missing rel='stylesheet' for styles
* Fix: assets not enqueueing correctly

= 3.0.2 =
* Enhancement: add aria-disabled to disabled fields
* Enhancement: make all strings translatable
* New: deprecate combobox field type (use select with 'stylisedUi' property instead)
* New: Token field type
* New: add 'stylisedUi' for select field type
* New: conditional logic for attributes

= 3.0.1 =
* Enhancement: add 'textMediaButton' property to files field type
* Fix: Editor showing complete folder structure when using Bedrock
* Fix: use overflow:clip again for folder structure strokes in Editor (not showing in Safari until better support)
* New: Date field type
* New: Date time field type
* New: Link field type

= 3.0.0 =
* Breaking: remove 'blockstudio/assets/script_name' filter
* Breaking: remove 'blockstudio/assets/style_name' filter
* Breaking: remove Scripts class
* Breaking: (Native blocks) require 'blockstudio' property for registration
* Fix: (Editor) block search not working correctly
* Fix: (Editor) styling inconsistencies on Safari
* Fix: (Native blocks) files type not working correctly if multiple attribute disabled
* Fix: inline style error if file doesn't exist
* New: (Editor) add possibility to add additional assets to preview Iframe
* New: (Editor) color themes
* New: (Editor) preview sizes
* New: ApiVersion file header option
* New: advanced asset enqueuing engine
* New: scoped styles

= 2.6.0 =
* Fix: PHP notice if Twig block has no fields filled out
* Fix: Wrong asset path when using Bedrock
* New: (Native blocks) files field
* New: (Native blocks) min and max props for text and textarea fields
* New: (Native blocks) add returnFormat property to select, combobox, checkbox and radio fields
* New: (Native blocks) bs_get_group helper function

= 2.5.0 =
* Enhancement: (Editor) UI enhancements
* Enhancement: (Editor) ability to add blocks to instances that don't have any blocks in it yet
* Enhancement: (Editor) use pointer-events:none on currently selected block in the editor list
* Enhancement: (Native blocks) rename colors and gradients to options in color and gradient fields
* Enhancement: (Native blocks) return value and label for select, radio and combobox fields
* Enhancement: (Native blocks) return value, slug and name for color and gradient fields
* Enhancement: (Native blocks) update checkbox to work with multiple options
* Enhancement: default title if no title is set, making it possible to register blocks without file headers
* Enhancement: use better method to get WordPress root folder name
* Fix: (Editor) assets couldn't be deleted
* Fix: (Editor) empty code when switching blocks
* Fix: (Editor) native blocks preview not working
* Fix: (Native blocks) blocks not rendering in editor
* Fix: (Native blocks) undefined array key errors for native blocks
* Fix: assets not enqueued if block uses $register variable
* Fix: explode errors
* Fix: normalize paths on Windows
* Fix: undefined array key errors if colors, typography or spacing were not defined with >PHP8
* New: (Editor) ability to edit block.json for Native blocks
* New: (Editor) possibility to create custom plugin if no Blockstudio instance is found
* New: (Editor) save file with cmd + s (Mac) or ctrl + s (Windows)

= 2.4.0 =
* Enhancement: Build:init now accepts an array as the first argument (recommended)
* Enhancement: Editor block search now check whole path instead of file name, giving better results
* Enhancement: use DIRECTORY_SEPARATOR for all hardcoded slashes
* Fix: Editor block search not working for nested folders
* New: native blocks

= 2.3.5 =
* New: add AlignContent file header option to set default when inserting
* New: add AlignText file header option to set default when inserting
* New: add SupportsAlignWide file header option
* New: add SupportsColor file header option
* New: add SupportsColorBackground file header option
* New: add SupportsColorGradients file header option
* New: add SupportsColorLink file header option
* New: add SupportsColorText file header option
* New: add SupportsHTML file header option
* New: add SupportsInserter file header option
* New: add TypographyFontSize file header option
* New: add TypographyLineHeight file header option
* New: add SpacingPadding file header option
* New: add SpacingMargin file header option
* New: add SpacingBlockGap file header option

= 2.3.4 =
* Fix: license activation not working for PHP 8+

= 2.3.3 =
* Fix: fields not showing when block name includes underscores
* Fix: blocks with underscores in name not being rendered by function
* Fix: don't hardcode 'wp-content' folder
* Fix: prevent unnecessary error logging
* Fix: correctly pass parameters to acf_render_block function when using Twig

= 2.3.2 =
* Fix: prevent error if ACF block rendered with blockstudio_render_block can't be found
* New: 'blockstudio/assets' filter to disable all assets enqueuing

= 2.3.1 =
* Editor: sort files like in a file system in list view
* Editor: use 'blockstudio/editor/users' to enable editor
* Fix: prevent double wp_footer and wp_head calls made from blocks

= 2.3.0 =
* Enhancement: add $wp_block and $context to Twig blocks (ACF)
* Enhancement: automatically add blocks to 'blockstudio' category if none is set
* Fix: set required PHP version to 7.4.0
* New: built-in code editor (beta)

= 2.2.0 =
* Fix: only render inline scripts and styles once
* Fix: render inline scripts and styles in reusable blocks
* Fix: use DIRECTORY_SEPARATOR instead of hardcoding ''/' fixing block folders not working when using Local on Windows
* New: blockstudio_render_block function to render blocks outside the editor (ACF only for now)

= 2.1.1 =
* Fix: PHP 8 warnings

= 2.1.0 =
* New: support for inlining styles and scripts

= 2.0.5 =
* Enhancement: change admin page slug
* Enhancement: don't hardcode wp-content folder name
* New: React based admin settings page

= 2.0.3 =
* Fix: use block_categories_all to register 'Blockstudio' category for WordPress installs using version 5.8.0 and above

= 2.0.2 =
* Fix: don't initialise if ACF Pro is not active
* Fix: prevent missing $settings variable error

= 2.0.1 =
* Enhancement: style and scripts are now being enqueued for blocks in every folder

= 2.0.0 =
* New: add support for Metabox 'context' attribute
* New: folder components
* New: 'blockstudio/style_name' filter
* New: 'blockstudio/script_name' filter

= 1.4.7 =
* New: add support for Metabox previews
* New: add support for defining previews in Twig

= 1.4.6 =
* Fix: remove unused functions
* Fix: spaces being removed when registered fields in Twig
* New: add IconBackground and IconForeground file header options
* New: add SupportsAlignText file header option
* New: add SupportsAlignContent file header option
* New: add SupportsFullHeight file header option

= 1.4.5 =
* Enhancement: replace Twig::compile with Twig::render

= 1.4.4 =
* Fix: scripts not being available
* Fix: Twig templates not being loaded correctly

= 1.4.3 =
* Enhancement: hide license once activated

= 1.4.2 =
* New: add possibility to exclude folders

= 1.4.1 =
* Fix: add 5.7.1 compatibility

= 1.4.0 =
* New: Timber/Twig support
* Enhancement: add tests for Twig files
* Fix: remove code editor experiment
* Fix: remove inline fields experiment

= 1.3.2 =
* Enhancement: include editor package again
* Fix: remove library reference

= 1.3.1 =
* Fix: include correct scripts

= 1.3.0 =
* Enhancement: add field group and name to attribute object
* Enhancement: make code editor external module
* Enhancement: make sure to always add Blockstudio category
* Enhancement: recursively remove all empty values in block array
* Enhancement: rename Blockstudio\Field::render to Blockstudio\Field::inline
* Enhancement: show filename in code editor
* Fix: make tested up to version 5.7
* New: Blockstudio\Scripts for easier development start
* New: support for MB Blocks (metabox.io)

= 1.2.7 =
* Enhancement: make blockstudio attributes an object
* Fix: clean up filterClass
* Fix: make 'tested up to version' 5.6.2
* New: Blockstudio\Field class to generate and display inline fields
* New: Blockstudio\Editor class to enable code editing inside Gutenberg

= 1.2.6 =
* Fix: make 'tested up to version' 5.6
* Fix: remove previous library and prepare for starter blocks
* New: file header support for 'anchor'
* New: file header support for 'custom class name'
* New: file header support for 'reusable blocks'
* New: file header support for 'parent'

= 1.2.5 =
* Enhancement: add a test suite of blocks to troubleshoot issues
* Enhancement: remove beta tag from filterClass
* Fix: enable defaults with recursive arrays (thanks Calvin!)
* Fix: make it possible to define categories with the 'blockstudio/default' filter
* Fix: make it possible to register blocks using file headers and $register variable in the same folder
* New: $settings variable
* Updater: make deactivate function static

= 1.2.4 =
* Enhancement: add wrapper to reusable block layout
* Enhancement: change section block to use array for block registration to make use of filters
* Enhancement: register 'blockstudio' block category
* Enhancement: rename column component to row
* Fix: prevent fields inside blocks from spilling over to other blocks

= 1.2.3 =
* Fix: updater take two

= 1.2.2 =
* Fix: updater again

= 1.2.1 =
* Fix: updater

= 1.2.0 =
* Enhancement: add notice to blocks in editor if they have no content
* Enhancement: modularise column component
* Library: add custom CSS, so that the Gutenberg sidebar can be used without problems
* Library: removed grid and two column block in favour of a unified 'section' block

= 1.0.9 =
* Enhancement: add possibility to add array as name for classFilter
* Text Component: make use of array in classFilter

= 1.0.8 =
* Fix: updater error

= 1.0.7 =
* Fix: current version

= 1.0.6 =
* Fix: file download mixed content error

= 1.0.0 =
* New: initial release
