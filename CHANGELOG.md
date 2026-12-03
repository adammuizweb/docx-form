# Changelog

## 0.7.0 - 2026-12-03

- Align dashboard typography and controls with Jyavani, move result actions
  into accessible vertical overflow menus, and show bulk-action reasons only
  when required for rejection or receipt revocation.
- Add guarded bulk PDF ZIP download for available generated PDFs and a
  multi-document print workspace; individual results expose view, download,
  and print actions.

- Fix the Columns icon and allow audited bulk receipt revocation for ready
  results, while keeping rejection restricted to pending results.
- Add global one-opening or expiring receipt access and a per-template lifetime
  cap, enforced on receipt, download, PDF, and print endpoints.
- Preserve entered line breaks in rendered previews and generated DOCX files,
  filling existing ruled table rows when a template provides them and wrapping
  longer paragraphs across those rows even without a manual Enter.
- Mark printed radio-option lists with a blue border around the selected
  option and strike through unselected options in previews and generated DOCX.
- Give selected options a stronger, roomier outline with rounded preview corners;
  render radio values consistently as black bold text without template red shading.
- Add filterable, configurable result table with guarded bulk rejection.
- Preview retained submissions and live result corrections in the dashboard.
- Allow audited correction and regeneration of immediate-download results.
- Render public form list and forms in the active Jyavani theme layout.

## 0.6.0 - 2026-12-03

- Separate submitted results from DOCX template management in the dashboard.
- Add permission-checked correction of pending results with optimistic versioning
  and plugin/Core audit records.
- Add a dedicated DOCX list, editor, archive action, and saved-template preview
  that renders document page artwork and defaults to blank public-style fields.
- Refresh dashboard navigation, menus, and responsive styling with localized
  interface text and versioned static assets.

## 0.5.0 - 2026-12-02

- Format calendar dates as DD-MM-YYYY in newly generated documents, previews,
  printed summaries, and submission details while preserving stored ISO values.
- Add permission-checked operator downloads of retained submission DOCX/PDF
  files with integrity verification and plugin/Core audit records.
- Show submitter names and references and paginate the submission list.
- Require Jyavani CMS 2.3.191+ for layout-free dashboard downloads.

## 0.4.3 - 2026-10-28

- Rebalanced long public forms into a clean responsive two-column workspace and
  removed the browser's nested fieldset chrome.
- Fit rendered DOCX pages to narrow preview surfaces while preserving the
  document spacing required by full-page letterhead artwork.

## 0.4.2 - 2026-10-28

- Allowed Site Owners to delegate every DOCX Form permission to dedicated
  least-privilege custom roles without granting general site administration.
- Advanced unchanged managed-import definitions between package releases
  without creating duplicate immutable template revisions or storage copies.

## 0.4.1 - 2026-10-28

- Fixed the nested audit route and added bounded server-side event pagination.
- Aligned the admin workspace with Core light/dark tokens and corrected linked
  button hover, focus, text-color, and underline states.

## 0.4.0 - 2026-10-28

- Added a dashboard preview-mode toggle and ephemeral rendered-DOCX previews
  for immediate-download forms, with partial typed validation, bounded request
  rates, private-stage cleanup, local pinned browser dependencies, and shadow
  fallback.

## 0.3.1 - 2026-10-28

- Expanded the public form workspace into a responsive one-quarter form and
  three-quarter live document preview, with descriptor-driven columns and a
  mobile single-column fallback.

## 0.3.0 - 2026-10-28

- Added immutable per-revision operator-review and immediate-DOCX workflows,
  with transactional server-side generation, a distinct `ready` status,
  append-only events, receipt revocation, and retention parity.
- Added backward-compatible managed import projections, retry-safe workflow
  upgrade and verification migrations, localized UI, and release contracts.

## 0.2.0 - 2026-10-27

- Added a generic, versioned batch-import API with exact source integrity,
  read-only planning, namespace locking, immutable revisions, Core audit, and
  a plugin-owned ownership ledger that rejects unmanaged or edited templates.
- Added append-only import-ledger migrations, complete schema verification,
  transactional private-file staging, and rollback-safe cleanup.

## 0.1.0 - 2026-10-27

- Initial MVP with immutable DOCX form revisions, typed descriptors, private
  storage, email OTP or self-declared identity, pending review, approved DOCX,
  optional trusted PDF conversion, source PDF controls, print views, domain
  events, local translations, shortcode integration, and verified packaging.
- Hardened DOCX/XML and PDF validation, cookie-bound expiring and revocable
  capabilities, transactional staging, canonical integrity hashes, bounded
  retention, stable GET/HEAD streaming, and complete schema verification.
