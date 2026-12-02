# ADR 0002: Integer-centime financial amounts and append-only movements

- Status: Accepted
- Context: Floating point introduces rounding errors and overwritten payment history is unacceptable for copropriété records.
- Decision: Store every MAD amount as integer centimes. Calculate allocations with integer arithmetic. Financial movements are append-only; corrections use reversal/adjustment entries. Link payments to charge_call_items through payment_allocations.
- Consequences: API resources format amounts as decimal strings for display. Tests cover rounding and remainder distribution. Never cast monetary amounts to float.
