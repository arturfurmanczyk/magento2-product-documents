# Furman_ProductDocuments

Product documents for Magento 2 catalog products: safety data sheets, labels,
instructions and any other type you define, per language and per store view.
Shown in the standard product page tabs (Luma and themes based on it).

- Admin: Catalog > Product Documents (documents and the missing-documents report)
- Downloads are counted per document, store view and day (no personal data).

## Requirements

PHP 8.1 or newer with `intl` and `mbstring`, Magento Open Source or Adobe Commerce 2.4.
The Magento modules it needs are listed in [composer.json](composer.json).
Mageplaza_ProductAttachments is not needed.

## Installation

With Composer, from the GitHub repository:

    composer config repositories.furman-product-documents vcs https://github.com/arturfurmanczyk/magento2-product-documents
    composer require furman/module-product-documents:1.0.0

Or copy the content of the repository to `app/code/Furman/ProductDocuments`
(`registration.php` must be directly in that directory). Then:

    bin/magento module:enable Furman_ProductDocuments
    bin/magento setup:upgrade

In production mode also run `bin/magento setup:di:compile` and
`bin/magento setup:static-content:deploy`.

The module is disabled for every store view until you enable it in the configuration.

## Managing documents

**Add or edit a document:** Catalog > Product Documents > Documents, then *Add Document* or a row.

| Field | Meaning |
|---|---|
| Title | Name shown to customers; taken from the file name when left empty |
| Type | One of the configured document types |
| Language | Language of the document |
| Version, Issue Date | Optional, shown on the product page |
| Active | Inactive documents are not shown or offered for download |
| Store Views | At least one |
| Sort Order | Order on the product page |
| PDF file | Required for a new document; leave empty when editing to keep the current file |
| SKUs | Products the document belongs to, one per line or comma separated |

Saving replaces the document's product assignments with the SKUs on this form. Unknown SKUs are
reported and left out.

**Assign from a product:** on the product edit page open the *Product Documents* section, select
documents and save the product.

**Delete:** *Delete* on the document's edit page removes the document, its assignments and its
download counts. The PDF file stays in the media directory.

**Missing documents:** Catalog > Product Documents > Missing documents lists simple and virtual
products sold in the report period that lack an active document of the required type in one of
the report languages, with a CSV export.

The permissions *Manage Documents*, *Documents Report* and *Configuration* can be granted
separately in the admin user roles.

## Configuration

Stores > Configuration > Furman > Product Documents.

| Setting | Scope | Default | Meaning |
|---|---|---|---|
| Enabled | store view | No | Shows documents and allows downloads |
| Title | store view | Documents | Title of the product page tab |
| Show file size | store view | Yes | |
| Show other languages | store view | Yes | Fall back to another language, clearly marked |
| Fallback languages | store view | en | Order of preference |
| Max file size (MB) | global | 25 | At most 50; PHP and web server upload limits apply too |
| Document types | global | built in | One `code\|Label` per line; empty means `sds`, `label`, `manual`, `other` |
| Document languages | global | empty | Empty means the languages of the store views |
| Old Mageplaza download links | store view | No | Answers `/mpattachments/file/...` |
| Report: Required document type | global | sds | The type every sold product should have |
| Report: Languages | global | empty | Empty means the languages of the store views |
| Report: Months | global | 12 | Sales period |
| Report: Ignored SKUs | global | empty | |

Type labels are translated with the usual Magento translation files.

## Multiple servers and remote storage

- Documents, assignments and download counts are kept in the database, so all web nodes see the
  same data and count into the same rows.
- Files are written and read only through Magento's media directory, under `furman/documents`.
  With more than one web node either share `pub/media` between them (for example with NFS), or
  keep the nodes in sync yourself, or use
  [Magento Remote Storage](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/storage/remote-storage/remote-storage)
  (AWS S3 driver). A file that has not reached a node is not found there.
- When you switch an existing shop to remote storage, copy the media files with
  `bin/magento remote-storage:sync`.
- Use a cache shared by all nodes (for example Redis) so that saving a document refreshes the
  product page everywhere, and set `http_cache_hosts` so that Varnish is purged.
- An upload is first received as a temporary file on the node that handles the request.

## Behaviour and limits

- Every active document is public: there is no restriction by login, purchase or customer group.
- A configurable product page also lists the documents of its child products. In the report a
  document of the required type on the parent counts for its children.
- Files are stored in the media directory under random names. A web server or storage bucket
  that publishes the media directory can serve them directly, also when the document is
  inactive or deleted; the module never removes a file.
- A whole file is held in memory while it is uploaded, imported or downloaded.
- The check for JavaScript and launch actions in PDF files is best effort: compressed object
  streams are not inspected. Upload only files from sources you trust.
- When `http_cache_hosts` is not set, Magento does not purge Varnish; purge it manually after
  changing documents.
- The public download URL has no rate limit of its own. Add one in the CDN or web server
  (`/productdocuments/file/*` and `/mpattachments/file/*`).

## Import from Mageplaza Product Attachments (optional)

    bin/magento furman:documents:import-mageplaza --language=en --dry-run

Then run it without `--dry-run`. `--type` sets the document type (default `sds`). The files are
read from `mageplaza/product_attachments/attachment_file` in the media directory.

Read the warnings: restricted files and files without a store view are imported inactive,
and rule-based product assignments are not carried over. A real run that imports documents
turns on the old download links. Both modules use the `mpattachments` path, so import, enable
this module and disable Mageplaza in one maintenance window.

## Tests

The unit tests run without a Magento installation. From the root of this repository, with a
[PHPUnit](https://phpunit.de) phar (or a globally installed PHPUnit):

    php phpunit.phar --no-configuration --bootstrap Test/bootstrap-local.php Test/Unit

## License

MIT, see [LICENSE](LICENSE).
