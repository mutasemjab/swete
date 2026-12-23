# Quotations and maintenance verification — 23 December 2026

## Customer quotations

On a quotation, use **Customer selection** to choose the revision number, then mark
it as the version prepared for the customer or the option accepted by the customer.
These actions record a choice; they do not send email or messages. The selected
revision has direct Arabic and English print links. Save as PDF in the print dialog.

Only one option in an option family can be accepted. Accepted options appear in
green in the list and option selector, with the accepted revision and its amount.
Editing a quotation archives the preceding revision and preserves both selections.
Even a selection submitted from a tab opened before an edit identifies the revision
by its stable number. New sibling options do not inherit customer selections.
Selections cannot be moved to an unrelated customer, quotation or tender.

Invoice/project conversion uses the exact accepted revision. Another option cannot
be converted while a different one is accepted. Changing acceptance is blocked after
conversion or submission as a variation order. Invoice conversion is repeat-safe.
Tender and standalone numbering collisions receive an additional `-Qn` suffix.

The A4 print includes branch identity, customer details, reference/revision/date,
all item descriptions and notes, photos where available, quantities and units,
converted prices, original item currencies, discount and total, installment amounts,
commercial terms, additional terms, notes and acceptance signature space. Table
headers repeat across pages; there is no forced empty cover page.

Newly saved quotes freeze quote/item exchange rates. Old records without historical
rates retain the existing current-rate fallback; this change cannot reconstruct
exchange rates that were never stored.

## Superheat and reports

The general calculator is under **Maintenance → Superheat calculator**, at
`/maintenance/superheat-calculator`. The former URL redirects to it. The technician
portal also has an offline calculator tab, independent of registered equipment.

Supported gases: R-22, R-134a, R-410A, R-407C, R-32, R-404A, R-507A, R-290,
R-600a, R-717, R-744, R-1234yf and R-1234ze(E). Pressure supports bar/psi/kPa/MPa;
temperature supports C/F/K. Gauge and absolute pressures are distinguished. The
default local atmospheric pressure is 1.01325 bar and can be changed for the site.

Superheat is suction-line temperature minus saturated-vapour temperature at suction
pressure. Blend calculations use the dew point. Pressure and refrigerant alone do
not determine superheat: incomplete, invalid or unsupported readings show a reason
instead of an invented value. Discharge pressure is not required. Zero readings,
multiple circuits, VRF low-pressure fields and recognised legacy labels are supported.
There is no universal normal band; configured equipment/model limits remain optional.

Results appear while filling the technician report, in saved reports and visits,
customer visit views, offline print, and newly generated original/approved PDFs.
The original technician snapshot stores the calculated values. Already-issued signed
PDF files are preserved. Office report creation also records measurement units.

Portable dew tables are generated with **CoolProp 7.2.0**, at 0.25 C spacing, within
each fluid's supported range. Runtime uses log-pressure interpolation without
extrapolation. PHP and offline JavaScript use the same data; Python/CoolProp are only
needed to regenerate it with `scripts/generate-refrigerant-pt.py`. Manually entered
company P–T points remain reference records and do not override the general calculator.

References: [CoolProp saturation API (Q=1)](https://coolprop.org/coolprop/HighLevelAPI.html),
[Danfoss superheat measurement](https://assets.danfoss.com/documents/latest/209375/AN393030959382en-000201.pdf),
[Danfoss equipment-specific superheat guidance](https://assets.danfoss.com/documents/latest/50920/AX268748862633en-000301.pdf).

## Technician search and workflow fixes

Code/manual search accepts Arabic symptom descriptions as well as codes, normalises
Arabic letter variants and digits, and recognises common Arabic/English symptom
aliases (for example `ضغط عالي`, `حساس الكمبريسر`, `ما ببرد`). It searches the actual
catalogue and saved manuals; it does not invent fault diagnoses. Cached data is
searchable offline, and the code catalogue downloads on first online opening.

Report saving rejects equipment belonging to another customer. Invalid numeric
answers roll back the submission/update rather than leaving a partial visit/report.
Existing content locks, material approvals and access restrictions remain enforced.
Missing permission labels were added without changing permission grants.

## Verification and deployment

Final PHP suite: **116 tests passed**. Both JavaScript check scripts and the three
browser scenarios below passed. All 45 changed/new PHP files passed syntax checks,
Blade templates compiled, and `git diff --check` reported no whitespace errors.

Automated coverage includes quotation revisions/selection/access/conversion/currency,
calculator units/ranges/dew tables/legacy fields, technician submission and frozen
PDF values, report customer consistency, atomic updates, existing maintenance flows,
permissions and the rest of the repository's PHP suite. JavaScript checks cover
Arabic search, portable calculations and all ten equipment form layouts.

Headless Edge scenarios use isolated SQLite databases and temporary storage:

- `tests/browser/quotes.cjs`: historical selection, accepted highlight, 24-item
  Arabic/English A4 print and PDF export, maintenance calculator.
- `tests/browser/technician.cjs`: offline drafts/photos/reload, Arabic problem search,
  manuals, calculator, signatures, queued sync and signed PDF.
- `tests/browser/report-forms.cjs`: office form editor, automatic equipment templates,
  dynamic counts/phases, retained readings, offline reload, live/frozen superheat,
  signed sync and office report form.

Comparison of all 7,646 table interval midpoints against CoolProp's direct dew-pressure
calculation found maximum interpolation error below 0.0001 C. This measures table
interpolation error, not refrigerant-model accuracy or field measurement accuracy.

Run `php artisan test`, `node tests/maintenance/search-superheat.mjs`, and
`node tests/maintenance/report-forms.mjs`. Browser scripts require Playwright and Edge;
set `PLAYWRIGHT_MODULE`/`BROWSER_EXECUTABLE` when they are not at the scripts' defaults.
Run browser scripts sequentially because they use the same local test port.

Apply the additive migration on another installation with:

```shell
php artisan migrate --path=database/migrations/2026_12_23_000001_add_quote_customer_selections.php
php artisan view:cache
```

The local `swete` database was backed up outside the web root before applying this
migration. No customer selection was populated and no production deployment occurred.
Open/reload the technician portal online after deployment so its service worker
downloads the updated offline assets before returning to offline work.
