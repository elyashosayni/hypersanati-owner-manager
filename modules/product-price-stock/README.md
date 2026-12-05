# Product Price and Stock Management

## Architecture

- Independent and modular implementation.
- WooCommerce CRUD APIs for product updates.
- Separate permissions for price and stock management.
- No duplication of product prices or stock data.
- No modification of existing sales workflows.

## Price Management

- Percentage increase and decrease.
- Fixed amount increase and decrease.
- Fixed target price for a single product only.
- Individual, current-page and all-filtered selection.
- Selection across pagination.
- Mandatory preview and confirmation.
- Positive prices only.
- Server-side validation.
- Duplicate execution prevention.
- Conflict detection before updates.

## Stock Management

- Increase, decrease and set stock quantity.
- No negative stock quantities.
- Respect WooCommerce inventory settings.
- No automatic activation of stock tracking.
- Separate access to priced out-of-stock products.

## Audit

- Record operator, timestamp and operation.
- Record previous and updated values.
- Conflict-aware rollback.

## Documentation

- Dedicated help page inside the owner panel.
- Direct help link from the management page.
- Practical examples and safety warnings.
- Persian user-facing interface.

## Compatibility

- Preserve direct-sale and pre-invoice workflows.
- Preserve automatic online-sale category synchronization.
- Preserve Torob integration.
- Read currency and precision from WooCommerce.
- Do not hardcode store-specific settings.

## Bulk Processing and Progress

- Process large operations in small batches.
- Display real server-reported progress.
- Show total, successful, failed and remaining products.
- Prevent concurrent conflicting operations.
- Warn users before closing or refreshing the page.
- Persist operation state for interruption recovery.
- Prevent duplicate price and stock updates.
- Revalidate product eligibility before each update.
- Display a final operation report.
- Document progress and recovery in the panel help page.

## Optional Informational Inventory

- Inventory management is limited to eligible online-sale products.
- Inventory quantity is optional and stored separately from native WooCommerce stock.
- Unknown inventory must remain distinct from zero inventory.
- Owners can register and edit inventory quantities.
- Online sales should update registered inventory without duplicate deductions.
- Zero inventory must not block direct checkout.
- Zero inventory must not remove products from the online-sale category.
- Low or zero inventory should generate an informational warning.
- Global WooCommerce stock settings must remain unchanged.
- Existing preinvoice products and workflows must remain unaffected.
- Torob integration and native product availability must remain unchanged.
- Physical store sales are not synchronized automatically.
- Inventory quantities are informational, not guaranteed warehouse balances.
