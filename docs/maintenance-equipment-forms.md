# Equipment-category maintenance forms

Forms now use the installed equipment category as their default scope. Every current or future unit under that category inherits the active form. The existing per-unit override still takes precedence. New equipment forms have no warehouse material/product binding; older product forms remain editable and can be explicitly converted using the category-form action.

The user approved the field definitions already supplied in `hvac-maintenance-app-2.zip`, with no starting materials and no inferred mappings for heat pumps, dry coolers or other equipment. The later pasted prompt referenced `app-built-in-forms.json`, but that file was not attached. `scripts/export-maintenance-report-forms.mjs` derives the canonical catalogue directly from the existing mobile definitions; it does not invent standard keys, thresholds or parts.

## Office editor

The report-template editor chooses an equipment category and a form type. It lists every standard row in order, including 1Ph/3Ph alternatives. Office staff can edit Arabic/English labels, reorder rows, hide standard rows, add free-text custom rows and set optional starting material descriptions/units. Protected phase/count controls cannot be hidden. Repeated labels retain `#`; custom keys must be `custom_` followed by eight lowercase letters/digits and have no repetition marker.

JSON import/export uses exactly `{ "<type>": { "rows": [...], "materials": [...] } }`, with `materials: null` for no starting parts. Unknown standard keys and keys belonging to a different type are rejected. Omitted standard rows are restored at their default positions. A category can have one active equipment form; existing category forms are retained by the seed and require deliberate office editing/conversion.

## Technician and reports

Selecting a registered unit automatically selects its category form, using cached definitions even offline. Each draft carries its own copy of the selected form, so refreshing office definitions does not rewrite a draft or signed submission. Compressors run from 1–5, circuits 1–3, and each supply/exhaust/return fan count independently from 0–5. A zero count removes that fan's readings. Phase changes show the existing source-defined 1Ph or 3Ph fields. Types without compressors/circuits do not acquire their fields.

Changing a count or phase retains earlier answers locally if that section is temporarily hidden; only currently visible fields enter the signed submission/PDF. Custom template fields appear once. New on-site custom items also use the required key shape. Configuration controls cannot be removed by the technician. Starting-material lines are descriptive report fields, not automatic warehouse issues.

The existing office report creation screen also expands these forms. Legacy open-report creation snapshots default concrete fields and a form definition; the technician can then adjust its phase/counts. Filled reports keep their original questions, answers and form definition when the template is edited. Existing approval locks and immutable signed-submission retries remain in place.

## Deployment

No live database migration or seed was run during development. Deploy the code, then apply the specific additive schema update and opt-in seeder:

```sh
php artisan migrate --path=database/migrations/2026_12_02_110001_add_dynamic_maintenance_report_forms.php --force
php -d memory_limit=512M artisan db:seed --class=MaintenanceEquipmentFormsSeeder --force
```

The schema adds nullable definition fields on templates/reports and keys/default answers on template fields. It does not rewrite saved reports. The seed is deliberately absent from `DatabaseSeeder`; do not run the full database snapshot seeder for this change.

The seed requires the completed reviewed HVAC data import. It resolves source category IDs through `maintenance_import_records` and verifies the previously reviewed import actor. It creates templates only when that category has no existing template. Repeating it preserves office edits, inactive templates and existing reports. An existing category template is reported as retained; convert it through the office editor if it needs the new form controls.

Reviewed source mappings:

| Source category | Form type | Units in supplied backup |
|---|---|---:|
| Chillers | `chiller` | 152 |
| Rooftop Units | `rtu` | 77 |
| Air Handling Units | `ahu` | 119 |
| Close Control Units | `ccu` | 6 |
| Fan Coil Units | `fcu` | 186 |
| Dehumidification Units | `dehumidifier` | 27 |
| Split and Ducted Air Conditioning Units | `split` | 319 |

These seven templates cover 886 of the 897 supplied units. The 3 heat pumps, 1 dry cooler and 7 other units remain unmapped as explicitly requested. Empty test/precision categories are not assigned a guessed template. VRF, cooling-tower and boiler definitions remain available in the editor for an administrator to associate with an appropriate category.

The earlier Bunny file-link migration remains separately pending in `database/pending`; it is not executed by this schema change or seeder.

## Validation

```sh
node tests/maintenance/report-forms.mjs
php vendor/bin/phpunit --filter "MaintenanceEquipmentFormsTest|TechnicianWorkflowTest|MaintenanceReportLockTest|MaintenanceBackupImportTest|MaintenanceDocumentFileLinksTest"
node tests/browser/report-forms.cjs
node tests/browser/technician.cjs
```

Browser tests require the external Playwright package described in `maintenance-field-workflow.md`. They use an isolated temporary SQLite database/storage and real browser CSRF, with no production services. The form browser scenario tests the office editor, automatic category selection, independent counts, preservation of collapsed answers, custom fields, offline reload, phase switching, signing/sync/PDF and the office report screen.

`tests/maintenance/rehearse-equipment-forms.php` uses the full supplied source in the guarded temporary rehearsal environment. It checks the seven mappings, 886-unit coverage, no inferred mappings/default materials, preservation of existing reports/equipment and reseeding after office edits. It supports the optional dedicated temporary MariaDB setup from `maintenance-backup-import.md`.
