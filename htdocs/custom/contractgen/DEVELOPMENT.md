# Development Guide — ContractGen

> Last reviewed: 2026-12-11
>
> Repository-local development/status handoff. The central rules live in `vanyolai/dolibarr/docs/VANYOLAI_DEVELOPMENT_GUIDE.md`.

## Repository role

```text
canonical source: vanyolai/dolibarr-contractgen
source branch:    main
consumer:         vanyolai/dolibarr (not integrated yet)
consumer prefix:  htdocs/custom/contractgen
subtree mode:     UNSQUASHED (proposed)
```

## Current implementation state

Module version **0.1.0**, module number 581300, rights 581301–581303.

- `Agreement` object (`class/agreement.class.php`), tables `contractgen_agreement`, `_payment`, `_doc`.
- Generation service `AgreementGenerator` (ODT fill via core odtphp, versioning).
- `CollaboraClient` for `/cool/convert-to/pdf`.
- `ContractGenPaperlessArchiver` reusing `/paperless/class/paperlessclient.class.php` and `/paperless/open.php`.
- Order tab, Create-menu hook, linked-object template, card, setup page, HU/EN langs.

Evidence level (2026-12-11): syntax checked; DB-backed and authenticated HTTP/UI tested on a local Dolibarr 23.0.4 (production branch) with MariaDB, a fake Collabora endpoint backed by LibreOffice, and a fake Paperless API. Not yet tested against the real Collabora and Paperless servers; not user accepted; not deployed.

## Architectural rules

- The customer order is the commercial source; the contract stores its own copy of amounts and texts so a signed contract does not change when the order does.
- Generated files are never overwritten; a version row records PDF/ODT names and the Paperless task/document id.
- Paperless remains owned by the `paperless` module (configuration, token, open.php resolver).
- Templates are user data in `documents/doctemplates/contractgen/`; the bundled copy is only a seed.

## Known risks / open points

- Collabora `net.post_allow` must allow the Dolibarr host, otherwise conversion returns HTTP 403.
- The bundled template carries the contractor's signature and stamp images from the sample.
- The registration number uses a configurable `idprofN` field; verify which one holds the cégjegyzékszám.
- No triggers or email sending yet.

## Next milestones

1. Acceptance against the real Collabora and Paperless servers.
2. Subtree integration into `vanyolai/dolibarr` production.
3. Optional: send contract by email through the native formmail flow; option to delete local PDFs after Paperless confirmation.

## Subtree integration

```bash
git subtree add \
  --prefix=htdocs/custom/contractgen \
  https://github.com/vanyolai/dolibarr-contractgen.git \
  main \
  -m "Add ContractGen subtree"
```
