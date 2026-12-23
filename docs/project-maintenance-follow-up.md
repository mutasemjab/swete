# Projects and maintenance follow-up

The 23 December quotation selections, print redesign, general superheat calculator,
Arabic technician search and verification details are documented in
[Quotations and maintenance verification](quotations-maintenance-verification.md).

Apply `php artisan migrate` when deploying this change. The additive migration preserves existing
single visit classifications by copying them to the new classification pivot table.

Approved projects (active, completed or cancelled) are readable by every signed-in employee,
including technicians. Review projects still require project/review access. Existing edit,
assignment and approval permissions remain in place. Execution dates are set in the project edit
form; a project under review must still pass the approval action before it becomes active.

`php artisan projects:notify-execution` records notifications for active team members: creator,
manager, engineer and foreman. The scheduler runs it hourly. It creates a start notification from
the execution start date and an end reminder from seven days before the end date. Missed runs
catch up while the project is active and has not ended. Each recipient receives each event once
per relevant date; changing the date allows a new reminder. No email is sent for these events.
The server must run Laravel's scheduler (`php artisan schedule:run` every minute). For local
development, `php artisan schedule:work` must remain running. Do not run these commands against
a production database merely to test them; the schedule includes existing maintenance email jobs.

Public local uploads are served through `/files/{path}` from `storage/app/public`, so installations
under a subdirectory do not need a storage symlink. HTTP(S) URLs are preserved, and old `storage/`
prefixes are normalized. Existing local files take precedence. If a file is absent locally, the
configured Bunny disk is checked before selecting its URL (cached for five minutes). This cannot
recover files that are missing from both storage locations. Private signed PDFs retain their
existing authenticated routes.

Equipment coverage can be set to warranty, maintenance contract, or neither. A new report inherits
the device's classification unless an explicit report classification is supplied in the office or
technician report form. The report keeps
its own value when equipment classification changes later. Existing reports remain unspecified
unless classified through their normal editable report form; approved report contents stay locked.

Visit classification accepts multiple active types. A note is required if any selected type
requires one. Only the maintenance manager can classify a signed visit, and classification closes it.

Report discussion is available to maintenance managers, maintenance staff, administrators and the
technician who created the report/visit. Technicians access their own reports through the follow-up
link in their portal. Comments show author and timestamp, remain available after report approval,
and notify the other active participants in the existing notification inbox. They are internal
and are not included in customer views or signed PDFs.
