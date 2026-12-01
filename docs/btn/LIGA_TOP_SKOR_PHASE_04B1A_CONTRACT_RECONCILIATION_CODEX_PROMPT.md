# Liga Top Skor — Phase 04B.1A: Contract v2.5 Reconciliation & HTTP Foundation Audit

## ROLE & INTENT

You are a Senior Laravel 13 / PHP 8.3 payment-integration engineer, banking protocol reviewer, and regression-test engineer. **Do not restart Phase 04B.1.** Reconcile the existing implementation against the **complete** BTN SNAP VA v2.04 specification and the newest internal **v2.5** contract, then apply only clearly justified corrections.

**Evidence already reported by the previous agent (verify against repository and test results; do not silently inflate claims):** a controlled live BTN DEV `POST /snap/v1/access-token/b2b` returned HTTP 200, `responseCode=2007300`, `responseMessage=Successful`, `tokenType=Bearer`, `expiresIn=900`; 10 mocked BTN tests passed (41 assertions). This validates **DEV token acquisition only**, not transaction HMAC acceptance, merchant routing, VA creation, or payment receipt. The first base URL issue was corrected; check it for regressions. Finance/PWA regression tests reported invalid-phone fixture failures under enabled Phone Registry.

## REQUIRED INPUTS — READ IN THIS ORDER

1. Current repository file `docs/btn/LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md` and determine its internal version.
2. User-supplied internal **v2.5** replacement of the *same file name*, especially **Section 21.1–21.9**, which contains **nine full Request Definitions, nine sample request JSONs, nine Response Definitions, nine success response examples, nine negative response examples**, and mismatch notes. The v2.5 file is supplied to the operator in ChatGPT; if not yet placed in the local repo, **STOP the merge portion and explicitly request the file**. Do not claim to have reviewed v2.5 if you actually read only v2.4.
3. The official BTN PDF in repo: `docs/btn/Dokumen Spesifikasi BTN OPEN API - SNAP Virtual Account Collections v2.04 (2).pdf`.
4. Existing Phase 04B.1 code: `config/btn.php`, `BtnSnapTokenClient.php`, `BtnSnapTokenSigner.php`, `BtnSnapTransactionSigner.php`, `BtnSnapTransactionRequestFactory.php`, `BtnSnapTimestamp.php`, `BtnSnapExternalIdGenerator.php`, token/request DTOs/exceptions, DEV smoke-test entry point and all associated tests. **Find real paths**; do not assume package/namespace locations.
5. Existing Phase 04A DeploymentModePolicy, BtnPaymentReadiness, BtnPaymentRouteResolver and tests.

**PDF extraction:** Do not rely on Word conversion. Use an available text-capable PDF parser, e.g. `pdftotext -layout` (if installed), Python PyMuPDF/pypdf, or render and inspect the relevant pages. If a parser is not available, report the limitation and use the verified text/screenshots and v2.5 contract without inventing any PDF content. The official PDF remains the source for documented technical API rules, and the internal contract is authoritative for agreed Liga Top Skor business behavior and annotated inconsistencies.

## TASK A — MERGE AUTHORITATIVE DOCUMENTATION FIRST

- Diff the repository's current v2.4/v2.3-derived Markdown with the provided **internal v2.5**.
- Merge, rather than blindly overwrite, preserving project-specific Phase 04A.2/04A.3/04B.1 additions where correct.
- Verify **each of all nine APIs** includes its full request-field table, complete sample request, response-field table, complete normal response, complete negative response, and a mismatch note.
- Keep original PDF sample quirks explicitly marked. For non-JSON-valid examples (notably inbound Payment), preserve the **verbatim example and a separately labeled syntax-only corrected fixture**; never silently invent field values.
- Preserve key business decisions: dedicated merchant Binna Banua is shared by all Tenant records; dedicated student uses `currentAccountNo:""`; dedicated SaaS is free; LTS student uses its Tenant Giro without fallback; LTS SaaS subscription uses `currentAccountNo:""`; credential switch is never automatic; phone payer identities Student/Tenant remain distinct; `tenants.phone` must never mirror `admin_contacts`.
- Retain `[BTN-PDF]`, `[BTN-SENIOR]`, `[LTS-DECISION]`, `[CODEX-REPORT]`, `[UNCONFIRMED]` evidence distinction.
- Do not modify original PDF. Do not place credentials or real tokens inside docs or sample fixtures.

## TASK B — IMPLEMENTATION-TO-CONTRACT GAP MATRIX

Create a concise table for every **actual existing Phase 04B.1 component**, showing: contract clause/page, inspected code path, test evidence, verdict `PASS | DEFECT | NOT_YET_IMPLEMENTED | NEEDS_BANK_CONFIRMATION`, and minimal correction.

Inspect all of:

1. Token B2B `POST /snap/v1/access-token/b2b` (service code 73), request `grantType:"client_credentials"`, optional `additionalInfo:{}`, response `2007300`, negative `4017300`; response `expiresIn` is documented as **string** `"900"`.
2. RSA `stringToSign = X-CLIENT-KEY + "|" + X-TIMESTAMP`; SHA256withRSA + base64 with **test-only** 2048-bit keypair.
3. Token headers `X-TIMESTAMP`, `X-CLIENT-KEY`, `X-SIGNATURE`, `Origin`; exact case and timestamp `YYYY-MM-DDTHH:mm:ss+07:00` (no milliseconds), and documented clock-skew tolerance.
4. Token-based service `stringToSign = HTTPMethod + ":" + EndpointUrl + ":" + AccessToken + ":" + lowercase(hex(SHA256(minify(RequestBody)))) + ":" + X-TIMESTAMP`; HMAC-SHA512 with API secret + base64.
5. Transaction headers `Authorization`, `Content-Type`, `X-TIMESTAMP`, `X-SIGNATURE`, `X-PARTNER-ID`, `X-EXTERNAL-ID` (alphanumeric, max 16, unique), `CHANNEL-ID` (5 digits, keep leading zero), `Origin`.
6. **Exact serialized JSON bytes** used for the body hash are the same bytes sent by Laravel HTTP. Do not sign one JSON serialization and transmit another. Preserve values including `currentAccountNo:""` (distinct from `null` or omitted) for later VA workflows.
7. URL handling when `BTN_BASE_URL` contains `/snap/v1`: avoid double prefix **and** ensure `EndpointUrl` in `stringToSign` is exactly the path used by BTN, excluding scheme/host/query unless the official contract requires otherwise. Test base URLs both with and without that prefix. Use strict host allowlist for real DEV smoke tests.
8. Token parse, validation, secure encrypted cache, expiry margin, cache partition by merchant/environment, concurrent token-refresh behavior, secret-redacted logs.
9. External-ID uniqueness/collision behavior under parallel requests; distinguish deterministic test IDs from real operation IDs.
10. Handling timeout, network error, 401 auth error, other 4xx, 409, 5xx, malformed JSON, provider HTTP 200 with business error, and ambiguous financial outcomes; no blind financial retry.
11. No unsafely reachable live bank operations, no automatic credential/mode switch, and correct separation of mode selection vs merchant/payment readiness.
12. Do not confuse **outbound** `/inquiry-va` with **inbound** `/inquiry` or `/payment`; future handlers must verify origin/signature and idempotency before affecting money.

## TASK C — NINE-API FIXTURE COMPLETENESS (DOCUMENTATION / PARSER ONLY)

From v2.5 Section 21, extract **sanitized sample fixtures** for all nine APIs and validate the examples that claim to be JSON. Maintain explicit notes about broken examples and table/sample mismatches; do not silently normalize bank inconsistencies.

**Do not implement Create/Inquiry/Update/Delete/Report/Status or inbound Payment/Inquiry workflows in this phase.** Fixtures can be used for upcoming 04B.2+ parser/contract tests but must not be presented as proof that financial operations are live.

Contract details requiring particular care:
- Status service code table `25` but sample responses `2002600`/`4012601`; `paymentFlagStatus:"01"` + `paidAmount:"0.00"` is **incomplete**, not paid.
- Report `virtualAccountData` is an ARRAY, `paidBills` is documented as a payment nominal rather than a transaction count.
- Inbound Inquiry `virtualAccountData` is an object in the sample but an array in a table.
- Inbound Payment sample JSON contains syntax errors and IDs exceeding limits in tables.
- Error `4012701` is **Access Token Invalid**, **NOT** evidence of an invalid BTN Giro destination.
- The exact semantics of 17-digit VA, `customerNo`, updating the VA number, callback signing, `currentAccountNo` merchant routing, and retry/settlement need provider evidence; avoid assumptions.

## TASK D — TEST & FIX THE REGRESSIONS CORRECTLY

- Re-run focused 04B.1 mock crypto/HTTP tests, dedicated/multi-mode tests, phone registry tests, and Finance/PWA tests.
- Investigate invalid-phone fixture errors with `PHONE_REGISTRY_WRITES_ENABLED=true` in isolated tests. Correct **test factories/fixtures** to generate valid unique E.164-compatible numbers where appropriate, rather than disabling global registry enforcement for real application code.
- Differentiate fixture-only failures from true Finance/PWA behavior regressions; document any unrelated pre-existing failures.
- Fix only proven in-scope code defects. No changes to real student/tenant data, billing logic, legacy migration tables or passwords.
- Prefer isolated PostgreSQL for concurrency/constraint-sensitive cases, mock HTTP for all transaction calls. Run Pint and scoped PHPStan; report honest pass/fail/skip counts.

## STRICT SAFETY SCOPE

- **NO additional live BTN calls** (even Get Token, which has already been confirmed once). An exception would require fresh explicit user approval.
- **NO** live Create VA, Update VA, Delete VA, Inquiry VA, Report VA, Status or inbound payment settlement.
- **NO** changes to live or local real credential values, token output, private key display, or unsafe logging.
- **NO** changes to current deployment mode / Owner authorization in this audit.
- **NO** staging/production changes, migrate:fresh or destructive migrations.
- **NO** speculative implementation of undocumented bank behavior.
- **NO** automatically proceeding to Phase 04B.2.

## REQUIRED REPORT — INDONESIAN

1. Confirm repository contract is now **internal v2.5**, including nine full sets of request / success / negative JSON.
2. Show implementation gap matrix with specific code paths and tests.
3. Confirm that the prior real DEV B2B authentication success is unchanged and was **not unnecessarily repeated**.
4. List any defects fixed and files changed.
5. Show exact focused test outcomes, including Finance/PWA fixture regression triage.
6. List unresolved BTN DEV/PIC-dependent issues separately from actual code defects.
7. Final GO/NO-GO for **implementing Phase 04B.2 using mocked VA operations**. This must be separate from GO/NO-GO for **real financial API calls**.

**STOP after Phase 04B.1A.**
