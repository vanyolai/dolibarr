# Changelog

All notable changes to this project will be documented in this file.

## [0.1.0] - Unreleased

### Added

- Contract (work agreement) object linked to a customer order and its third party, with draft, signed and canceled states.
- Order tab with count badge, "Create contract" entry in the order's Create menu and native linked-object block.
- Contract form prefilled from the order: subject from order lines, net/gross amounts, customer contact as signatory, defaults from setup.
- Payment schedule rows (label, net amount, due, condition), each optionally linked to a completion certificate of the same order.
- ODT template filling with Dolibarr's bundled odtphp: standard Dolibarr substitution keys plus `{contract_*}` keys and repeated blocks for obligations, terms and the payment schedule.
- Bundled Hungarian "Vállalkozási szerződés" template derived from the customer's sample, installed into `documents/doctemplates/contractgen/` on activation.
- PDF conversion through the Collabora Online `convert-to` API, with a connection test on the setup page.
- Versioned output: every generation creates `<ref>_v<N>.pdf` (and optionally `.odt`); earlier versions are kept.
- Automatic archiving of each PDF in Paperless-ngx through the Paperless module client, with tag, a Dolibarr link on the order and a manual "Send to Paperless" retry.
- Setup page: Collabora URL/timeout/TLS, Paperless options, default template, registration-number field, bank account, default texts, template upload.
- Hungarian and English translations.
