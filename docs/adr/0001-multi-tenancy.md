# ADR 0001: Single database with tenant_id isolation

- Status: Accepted
- Context: Moroccan syndic operators need data separation without the operational overhead of a database per customer.
- Decision: Use one MySQL database; tenant-owned rows carry a non-null tenant_id. Apply a BelongsToTenant global scope for safe defaults, derive tenant identity from authenticated membership, and enforce tenant ownership again in policies and service boundaries.
- Consequences: Cross-tenant feature tests are required for every tenant-owned resource. Never trust tenant_id submitted by the browser. Background jobs must carry and validate tenant context explicitly.
