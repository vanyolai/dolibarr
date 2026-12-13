# Dolibarr Contract Generator (contractgen)

Dolibarr 23 external module that creates work contracts ("vállalkozási szerződés") for customer orders from an ODT template, converts them to PDF with Collabora Online and archives every PDF in Paperless-ngx.

Module path inside Dolibarr: `htdocs/custom/contractgen`.

## Features

- **Contract per order.** "Create contract" in the order's Create menu and a *Contracts* tab on the order. The contract is linked to the order with the native related-object mechanism.
- **Prefilled form.** Subject from the order lines, net and gross amount, customer contact as signatory, payment term and default texts from the setup.
- **Payment schedule.** Free rows (label, net amount, due, condition). Each row can point to a completion certificate of the same order (module `completioncertificate`).
- **ODT templates.** Templates are normal `.odt` files that can be edited in Collabora or LibreOffice. All standard Dolibarr ODT keys work (`{mycompany_name}`, `{company_name}`, `{object_ref}`, …) plus the module's own keys listed below.
- **PDF through Collabora.** The filled ODT is posted to `<collabora>/cool/convert-to/pdf`. No LibreOffice is needed on the Dolibarr server. Without Collabora the ODT is still produced.
- **Versions.** Each generation creates `SZ-YYYY-NNNN_vN.pdf` (and `.odt` if enabled). Older versions are never overwritten.
- **Paperless.** Every PDF is uploaded through the `paperless` module's server-side client (token never reaches the browser), tagged, and linked on the order. Failed uploads can be retried per version.
- **Lifecycle.** Draft (editable) → Signed (locked, can be set back to draft) → Canceled. Draft and canceled contracts can be deleted; documents already in Paperless are kept.

## Requirements

- Dolibarr 23.x, PHP 8.1+, PHP cURL.
- Module *Customer orders*.
- Optional: module `paperless` (configured) for archiving, module `completioncertificate` for payment/certificate links, module *Banks* for the bank account in the contract.
- A Collabora Online server reachable from the Dolibarr server for PDF output.

## Collabora configuration

The Collabora server only accepts conversion requests from allowed hosts. Add the Dolibarr server's IP address to `net.post_allow` in `coolwsd.xml`, for example:

```xml
<post_allow desc="Allow POST from these IPs">
  <host desc="Dolibarr">192\.168\.1\.20</host>
</post_allow>
```

Restart Collabora, then use **Test Collabora connection** on the module setup page.

## Installation

```bash
cd /path/to/dolibarr/htdocs/custom
git clone https://github.com/vanyolai/dolibarr-contractgen.git contractgen
```

Enable **Contract generator** in Home → Setup → Modules, then open its setup page.

## Template keys

Single values:

| Key | Value |
| --- | --- |
| `{contract_ref}` | Contract reference (SZ-YYYY-NNNN) |
| `{contract_version}` | Version number being generated |
| `{contract_date}`, `{contract_place}` | Date (long Hungarian format) and place of signing |
| `{contract_date_signed}` | Date marked as signed |
| `{contract_customer_signatory}` | Customer representative |
| `{contract_subject}` | Subject (multi-line) |
| `{contract_amount_ht}`, `{contract_amount_ttc}`, `{contract_amount_vat}` | Amounts with currency |
| `{contract_payment_days}` | Payment term in days |
| `{contract_mycompany_regno}` | Own registration number (field chosen in setup) |
| `{contract_bank_account}` | Bank account number (setup, or the invoice default account) |
| `{contract_order_ref}`, `{contract_order_ref_customer}` | Order references |

Repeated blocks (one entry per line of the text field):

```text
[!-- BEGIN contractorduties --]{contractorduties_item}[!-- END contractorduties --]
[!-- BEGIN customerduties --]{customerduties_item}[!-- END customerduties --]
[!-- BEGIN completionterms --]{completionterms_item}[!-- END completionterms --]
[!-- BEGIN otherterms --]{otherterms_item}[!-- END otherterms --]
[!-- BEGIN payments --]{payment_label} {payment_amount} {payment_amount_ttc} {payment_due} {payment_condition}[!-- END payments --]
```

A block may wrap a whole paragraph or list item. Inside a table row use `[!-- BEGIN row.payments --]` … `[!-- END row.payments --]`, as in core Dolibarr ODT templates.

## Bundled template

`doctemplates/template_vallalkozasi_szerzodes.odt` is derived from the owner's Word sample. On module activation it is copied to `documents/doctemplates/contractgen/` (never overwritten), where it can be edited or replaced from the setup page. It still contains the sample's header/footer, logo, and the contractor's signature and stamp images.
