# Mapping Craft entries

Choose a Channel or a Craft 5 Structure and an example for the selected Craft site. Delivery must write to just the destination site. Singles are preview only.

## Destination and URL

For a Structure, select a live example at the intended level under the intended parent. New entries are siblings of that example. Keep the example and its ancestors live. A fixed landing page cannot be used to create siblings with distinct URLs. If the branch or URI format changes, review the design and sync it again.

The section sync button shows the URL prefix derived from the example. For example, a three-level structure can use either /catalog/branch/ or /repairs/ at its deepest level. When more than one parent has the same URL prefix and content type, the URL alone cannot select between them. Choose a single example branch for that route. A top-level page without a section prefix can use the content type default.

Channels can also use a category in the URI, such as news/{topics.one().slug}/{slug}. Choose an example in the intended category and keep its category selection for that prefix. Delivery stops if Craft generates a different URI from the requested destination.

## Formatted fields

Use Introduction for a summary, Complete formatted article for the main body, or Custom purpose with a name and instructions. Only the complete article asks NOVA for the full article source. Map either the entire field or its individual elements. The preview can select a paragraph and its containing field separately. Where content is repeated or hidden, use the field list to confirm the destination.

A theme may hide text until an animation starts. The sandbox keeps site scripts disabled and reveals transparent matched fields and their wrappers inside the preview.

For a supported Matrix layout, the block number and field label identify the destination. A synchronized layout follows the original block identity. Recheck the layout after changing its structure. Single Hyper URL and email links without a suffix support independent destination and text mapping. A single internal Hyper entry link in a Matrix block retains its original destination and label. Other link kinds may require native duplication.

## Shared and automatic sections

A Matrix layout can interleave editable columns with shared entries and automatic sections. A call to action selected through an Entries field keeps its reference. Editing a nearby mapped column leaves the linked entry unchanged. If a template fetches reviews automatically, the block keeps its place and display settings. The template continues to choose the reviews. Neither source supplies editable page text through that block.

## Embedded entries

Craft 5 can duplicate standalone CKEditor entries such as a button between paragraphs. Use a live example. The example must remain available, and the synchronized article must still match it. Preview highlighting targets the surrounding article text. Button contents stay native.

An entry after two complete text blocks remains after two blocks. A list counts as one block. Entries at the start or end stay there. If the replacement is too short to retain text on both sides, delivery stops. Inline embeds, unknown markup and references without independent ownership are unsupported. The same design can map separate Matrix fields. Craft duplicates the native entry and NOVA restores the mapped Matrix fields from their synchronized snapshots. A Matrix field that itself contains unsupported children stays unavailable.

## Images and categories

A field limited to a single volume can accept one existing image by URL if its native selection rules permit it. An eligible category field can accept one existing category URL from its configured group and target site. Use the exact public URL. Categories requiring automatically selected ancestors are excluded. Both mappings replace the selection when a value is supplied, even if the field allows several items. Choose Keep to copy all existing selections. These options do not import files or create categories.

## SEOmatic

An existing custom title or description stays in place unless its override is explicitly selected. Each selected override needs a plain text value. If an editor switches the target back to inheritance, review the mapping before sending another version.

## Local verification

Tested with Craft 5.12.6, PHP 8.3.37, CKEditor 5.11.2, Hyper 2.3.19 and SEOmatic 5.1.25 in an isolated development installation. With the local example installation ready, install Hyper and SEOmatic and run the following from the mounted plugin directory in the web container. Use a disposable site only. The tests create sample entries and drafts.

```sh
php dev/dutch-editorial.php
php tests/hyper.php
php tests/native-layouts.php
for variant in flat nested generic native; do NOVA_LAYOUT_ROUTES=$variant php tests/native-layouts.php || exit 1; done
php tests/embedded-article.php
php tests/seomatic-preview.php
```

The layout test runs a loopback template service, resolves its saved revision and renders native drafts. To test selection using the same samples, set NOVA_LAYOUT_DOM_TEST=1 when running tests/native-layouts.php and pipe its output to node tests/preview-paragraphs.cjs --native with jsdom 26 available. DOM checks simulate geometry. For real viewport and click tests, install playwright-core and its matching Chromium, supply NOVA_LOCAL_PASSWORD for the local editor and run node tests/preview-browser.cjs. Set NOVA_LAYOUT_ROUTES=1 for the Structure and category route browser checks. The test saves rules on disposable examples at localhost:18751. It blocks other origins and uses an isolated context. Set NOVA_TEST_ARTIFACTS to an existing private output directory to capture screenshots.
