# Owner Manager Shared UI

## Notifications

- Fixed notification position at the top of the viewport.
- Success, error, warning and information states.
- Standard notification duration: 5000 milliseconds.
- Final bulk-operation report duration: 10000 milliseconds.
- Manual dismissal.
- Multiple notification support.
- Accessible status announcements.
- No automatic page scrolling.

## AJAX Operations

- Preserve current scroll position and page state.
- Server-side permission and nonce validation.
- Prevent duplicate submissions.
- Disable active controls during processing.
- Handle network and server errors.
- Never report success before server confirmation.
- Preserve existing non-AJAX fallback where appropriate.

## Progress

- Display real server-reported progress.
- Show total, successful, failed and remaining items.
- Display elapsed time.
- Display estimated remaining time when reliable.
- Keep progress visible until completion.
- Warn before leaving during active operations.
- Support interruption recovery.
- Display final operation report.

## Integration

- Shared infrastructure for all Owner Manager modules.
- Preserve existing business logic and security checks.
- Migrate existing modules incrementally.
- Reuse shared panel design standards.
