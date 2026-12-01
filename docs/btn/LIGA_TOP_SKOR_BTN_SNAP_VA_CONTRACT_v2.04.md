# Liga Top Skor — BTN SNAP Virtual Account Integration Contract

**Status:** Working integration contract / controlled reference (not an assertion that all merchant capabilities are enabled)  
**Version:** 2.10 — 19 October 2026 — recorded BTN PIC instruction to send empty-string `paymentCode` for Create VA; official BTN document remains v2.04
**Baseline notice:** This file preserves the available internal v2.4 contract (itself reconstructed from v2.2 and user-reported Phase 04A.2/04A.3 v2.3 decisions). The actual Windows repository may contain additional newer edits that are not visible here. An AI agent MUST diff/merge with the current local repository file before replacing it; never discard valid local v2.3/v2.4 additions.  
**Source:** *Dokumen Spesifikasi BTN OPEN API — Virtual Account Series v2.04*, 52-page BTN PDF, revision 21 Oct 2025; PIC BTN confirmation; agreed Liga Top Skor requirements.  
**Scope:** Laravel backend Liga Top Skor / Filament tenant + platform / Student PWA; BTN VA only.  
**Data classification:** Internal technical reference. No credentials, real bank accounts, private keys, access tokens, or real customer numbers belong in this document.

**Changelog v2.5 (Liga Top Skor internal; official BTN specification remains v2.04):**
- Added **Section 21: complete original PDF request, normal response, and negative response body** for EACH of the nine APIs, with granular request and response field tables and source page references. Preserved documented contradictions and broken JSON verbatim, with minimally syntax-corrected fixtures separately labeled.
- Added **Section 1C** documenting both unresolved `customerNo` identity strategies, their phone-change/reconciliation tradeoffs, and the BTN confirmation required before changing the current phone-derived mapping.

**Changelog v2.6 (Liga Top Skor internal; official BTN specification remains v2.04):**
- Removed `BTN_CREDENTIAL_OWNER_TYPE`, `BTN_CREDENTIAL_OWNER_KEY`, and `BTN_CREDENTIAL_OWNER_TENANT_ID` as runtime configuration requirements. Each deployment uses its one installed BTN credential set; expected internal merchant identity is derived from the saved deployment mode.
- Added an explicit, mode- and credential-fingerprint-scoped Platform operator confirmation before payment readiness. The confirmation records no secrets and does not create or switch credential profiles. A mode change does not carry confirmation to a different merchant mode or changed credential/key context.
- Clarified that historical merchant identity columns and VA/payment snapshots remain immutable audit history; they are not environment configuration inputs.

**Changelog v2.7 (Liga Top Skor internal; official BTN specification remains v2.04):**
- Recorded the first real BTN DEV Create VA result for dummy invoice `INV-01A145FF-2D049B0C3E3D`: HTTP 400, responseCode `4002702`, responseMessage `Invalid Mandatory Field additionalInfo paymentCode`; the request omitted `paymentCode`, was rejected, and created no confirmed BTN VA or payment.
- Recorded that the DEV response reports the absent field as invalid for this request, in conflict with the PDF's optional marker. This response does not establish a valid code, change the documented optionality, or resolve whether the behavior is caused by DEV validation/configuration.
- Recorded the KDMP source audit: `paymentCode` is populated from application metadata; internal KDMP payable categories map to `001`–`004`, with a provider fallback `000`. Its matching test uses mocked HTTP only. These values are not verified BTN merchant configuration or accepted Liga Top Skor codes. The sample `330088` remains illustrative, not a confirmed value.
- Recorded that Liga Top Skor has no verified source mapping for `paymentCode`. A second Create may only be explicitly invoked after BTN confirms the value/rule; the rejected operation must remain immutable history and must not be replayed by reusing its idempotency key.

**Changelog v2.8 (Liga Top Skor internal; official BTN specification remains v2.04):**
- Reaffirmed that `[BTN-PDF]` defines `additionalInfo.paymentCode` as optional String, maximum 11 characters. The first DEV `4002702` response conflicts with that definition for the tested request; it does not make `paymentCode` mandatory in Liga Top Skor or establish a universal BTN rule. The discrepancy remains unresolved with BTN.
- Audited the stored rejected Create VA request snapshot: `additionalInfo` was an object containing `description`, `payment`, and empty-string `currentAccountNo`; `paymentCode` was absent. No null fields were present. The 12-digit `customerNo`, 17-digit visible VA, 19-digit `trxId`, string amount, and `IDR` currency had the expected types/lengths.
- Liga Top Skor request serialization omits a null `additionalInfo.paymentCode`, serializes an explicitly supplied string only when it is no longer than 11 characters, and does not create a fallback. The Create VA lifecycle supplies the PIC-confirmed empty string. HMAC signing and HTTP transmission use the same serialized body bytes.

**Changelog v2.9 (Liga Top Skor internal; official BTN specification remains v2.04):**
- Operator reports a renewed BTN confirmation that `additionalInfo.paymentCode` is optional. At that point the reported Liga Top Skor behavior was to omit it when no explicit valid value existed; the observed DEV `4002702` remained a provider-profile discrepancy and was not permission to invent a value. The following v2.10 note supersedes this behavior for Create VA.
- Operator reports BTN confirmed that Update VA is intended to redirect the transaction reference to the selected invoice while retaining the payer's VA number. Liga Top Skor implements this for an explicit `/payment` request on a different invoice: submit Update with the target invoice description/amount and a new `trxId`; change the local invoice/attempt association only after the Update response matches and succeeds.
- Callback mapping follows the currently confirmed `trxId`; a callback with the prior reference after a redirect is held for reconciliation and is never assigned to the new invoice. This is Liga Top Skor's safe handling policy; exact BTN behavior for already-in-flight old-reference payments still needs operational clarification.

**Changelog v2.10 (Liga Top Skor internal; official BTN specification remains v2.04):**
- Supersedes v2.9's prior instruction to omit `paymentCode` when no explicit value exists. Operator reports a direct BTN PIC instruction for Create VA: send `additionalInfo.paymentCode` as the empty string `""`. This is a literal empty-string value, not an omitted field, null, generated code, or fallback. The PDF continues to mark the field optional (String, maximum 11); this implementation-specific instruction records the bank PIC guidance for the tested merchant flow.
- Updated Liga Top Skor's Create VA payload to include `paymentCode: ""`. The previous request rejected with `4002702` was sent before this change with `paymentCode` absent; its encrypted snapshot and rejected history remain unchanged. No retry or new BTN request is implied by this documentation update.
- Update VA serialization remains unchanged by this Create-specific instruction. The HMAC is computed from the exact serialized body containing the empty string.

**Changelog v2.4 (preserved):**
- Reconciled nine API request/response contracts against user-shared official BTN PDF screenshots and the bundled 52-page PDF, including success/error samples, conditional fields, length conflicts, inbound/outbound direction, and provider error classification.
- Verified token headers, transaction headers, RSA SHA256withRSA token signature, token-based HMAC-SHA512 signature, JSON minification and SHA-256 hashing, WIB timestamp and 120-second tolerance; distinguished illustrative no-token RSA examples from token-based outbound operations.
- Applied **final Phase 04A.2 business correction**: dedicated/Binna Banua mode may contain unlimited Tenant rows; every Tenant may use the same Binna Banua merchant credential with explicit empty `currentAccountNo`; all Tenant SaaS subscriptions are free. A per-Tenant dedicated whitelist/selector and exact-one-Tenant constraint are NOT permitted.
- Historical Phase 04A.3 report recorded mode as `NULL` at that time. Its single-user authorization requirement is superseded by this contract update: any active Platform account may use Switch Mode. Current DB mode and BTN readiness must be checked at runtime; mode configuration remains separate from payment readiness.
- Preserved E.164 global phone registry local cutover Phase 03B.3C, mode-specific giro rules, and no-verification tenant giro save policy.
- Added exact unresolved bank/provider questions, particularly inbound Inquiry/Payment authenticity/retry and LTS dynamic Giro routing.

**Evidence rules:** `[BTN-PDF]` is the official bank document. `[BTN-SENIOR]` and `[BTN-PIC]` are user-reported confirmations, not an additional PDF guarantee. `[LTS-DECISION]` is architecture/business policy. `[CODEX-REPORT]` describes reported code/test/runtime status, not independent live repository verification. `[UNCONFIRMED]` blocks claiming real payment readiness; it does not prevent safe, offline implementation using fakes.

> **INSTRUCTION TO ANY AI AGENT:** Read this document before implementing BTN integration or phone-number logic. Distinguish `[BTN-PDF]`, `[BTN-PIC]`, `[BTN-SENIOR]`, `[LTS-DECISION]`, `[REPO-VERIFIED]`, `[REPO-VERIFY]`, and `[UNCONFIRMED]`. Never convert `[UNCONFIRMED]` into implementation fact. If a required bank rule is not covered here, stop that bank-dependent portion and record the open question. Do not search unrelated payment gateways for substitute BTN behavior. Never expose secrets. This document is a curated source extracted from a confidential original PDF; it is not a claim that the bank approved every business flow.

## 1. Evidence precedence and agreed boundaries

- `[BTN-PDF]`: precise specifications explicitly contained in BTN VA v2.04, with source page indicated.
- `[BTN-PIC]`: accepted direction communicated by the user's BTN PIC. Selected visible VA length **17 numeric digits**: **5-digit partner service prefix + 12-digit payer phone-based customer number**. Treat this selected format as fixed for the current BTN integration, not as a universal BTN rule for other merchants.
- `[BTN-SENIOR]`: user-reported direct clarification from a senior BTN contact: the provisioned credential represents a default beneficiary bank account for that merchant. This is distinct from what is explicitly stated in the PDF. It is accepted as this project’s merchant provisioning fact and must be verified in DEV for each new credential deployment.
- `[LTS-DECISION]`: product rule, not a bank guarantee.
- `[REPO-VERIFIED]`: findings grounded in a dated Codex repository report, not direct inspection by this document’s author. Treat as a starting point and confirm against code before changing it.
- `[REPO-VERIFY]`: agent must inspect existing code to determine exact implementation and naming; never invent files, tables, fields or paths.
- `[UNCONFIRMED]`: cannot be established from the available official PDF or PIC confirmation; requires written BTN agreement or DEV test evidence where appropriate.

**Decisions:**

1. **Student** is the payer of SSB invoices in both modes. **Tenant** is a VA payer for SaaS invoices **only in multi-tenant mode**. **Platform/Owner never has a payer VA**. Dedicated single-tenant mode has **no SaaS invoice, checkout, or Tenant VA for subscription**. `[LTS-DECISION]`
2. Student's VA uses that student's phone; only in multi-tenant mode, Tenant subscription VA uses **`tenants.phone` (official organization phone)**. `tenants.admin_contacts` contains separate contact persons and MUST NOT overwrite or mirror `tenants.phone`; do not substitute Guardian/admin phone. `[LTS-DECISION / REPO-VERIFIED]`
3. **Receiving bank account input is mode-dependent.** In `dedicated_tenant` mode, **neither Platform Owner nor any Tenant needs a bank account input**: **all Tenant student payments** use the one Binna Banua BTN merchant credential's default receiving Giro, regardless of the number of stored Tenant records. Every Tenant remains logically isolated by `tenant_id`; all Tenant SaaS access is free. A second development Tenant is permitted and technically shares the merchant if used. In multi-tenant mode, **Platform Owner still needs no bank account input** because its own provisioned BTN credential has a default Jubelse receiving account; **each tenant enters its receiving account** for student invoices. **Immediately save Tenant Giro data without any bank-side lookup, app verification, internal approval or verified/unverified flag.** BTN may reject a transaction at Create/Update-time; handle the real provider response without deleting the stored account. A voluntary account lookup is only a FUTURE idea, not current implementation. `[BTN-SENIOR / LTS-DECISION]`
4. Global **international** phone uniqueness across all distinct identities and tenants, regardless of display formatting. Use `giggsey/libphonenumber-for-php`; canonical identity phone is **E.164**. Same phone mirrored by verified same identity is one claim, not a conflict. `[LTS-DECISION]`
5. `+6285...`, `6285...`, and `085...` forms representing the same Indonesian number must collide; likewise equivalent international representations. Database-level enforcement must cover all relevant tables via a central phone claim/registry or equivalent mechanism. `[LTS-DECISION]`
6. **E.164 is not BTN customerNo**. A valid international phone does not automatically produce a 12-digit BTN customer number. No truncation, arbitrary padding, country-code stripping, hashing, or made-up conversion. When format is ineligible, reject BTN checkout safely pending an approved mapping; phone registration itself can remain valid. `[LTS-DECISION]`
7. VA persists and is reused for valid subsequent attempts, but each invoice checkout/payment attempt is distinct. A PWA refresh never causes blind Create VA. Safe single provider-payable checkout context per VA until bank correlation behavior is established. `[LTS-DECISION / PROPOSED SAFETY]`
8. Phone number change may require **a new VA generation**. **Do not assume Update VA can change the number of an existing VA.** Preserve old VA/payment records; keep old phone claimed/reserved until the VA cannot receive misattributed payments. `[PROPOSED SAFETY / UNCONFIRMED BTN RENNUMBERING]`
9. Finance Student offline/manual payment flows must not be broken. The SaaS invoicing/payment domain is **enabled only in multi-tenant mode**; existing `finance_bills` with mandatory `student_id` stays the student-invoice domain. `[LTS-DECISION / REPO-VERIFY]`
10. Distinguish `paid` (bank payment confirmed) from `settled` (actual movement/reconciliation of funds). Do not assume automated fees, split disbursement or settlement verification exists in BTN v2.04. `[LTS-DECISION / UNCONFIRMED]`
11. **One shared backend/frontend codebase, two deployment-level operational modes**: `dedicated_tenant` (Binna Banua) and `saas_multi_tenant` (LTS). An active Platform account may request an operational mode change, but it must NOT change BTN ENV credentials, reassign bank recipients retroactively, or proceed while transactions are unresolved. See Section 1A. `[LTS-DECISION / PROPOSED SAFETY]`


## 1A. FINAL deployment modes and receiving-account routing — 16 Oct 2026

**This section is normative.** It supersedes earlier drafts requiring exactly one Tenant row, an exclusively selected dedicated Tenant, or bank credential readiness before saving the application mode.

### What is confirmed, and by whom

- `[BTN-PDF]` Create/Update VA declare `additionalInfo.currentAccountNo` as **optional String max 16**, description **"Nomor Giro Tujuan"**. Examples send an explicit empty string. The PDF does not guarantee merchant-level dynamic Giro routing purely by field presence.
- `[BTN-SENIOR]` The provisioned merchant credential represents its default bank-side Giro: Binna Banua's credential → Giro Binna Banua; Jubelse/LTS credential → Giro Jubelse. The user's bank contact explained that an empty `currentAccountNo` targets the default and a nonempty Tenant Giro is intended to route Student payments in LTS. These merchant-specific routing outcomes must be verified through the actual bank DEV/UAT profile.
- `[LTS-DECISION]` The `dedicated_tenant` and `saas_multi_tenant` modes are **deployment-wide business settings**, NOT a SQL row-count constraint or a per-Tenant choice. No code path may swap secret credentials automatically.

### Routing matrix — normative intended application behavior

| Mode | Payment purpose | BTN merchant credentials | `additionalInfo.currentAccountNo` | Intended recipient | Rules |
|---|---|---|---|---|---|
| `dedicated_tenant` / Binna Banua | Student Finance VA for **ANY valid Tenant** | The single provisioned Binna Banua merchant | `""` | Default Binna Banua Giro | Unlimited Tenant rows; no payer whitelist/selector; preserve invoice/VA/receipt `tenant_id` isolation. |
| `dedicated_tenant` | Tenant subscription SaaS | **Do not issue VA** | N/A | N/A | All Tenants have free SaaS access; no payable subscription invoices or nonpayment lock. |
| `saas_multi_tenant` / LTS | Student Finance VA | Provisioned Jubelse merchant | **Saved, nonempty BTN Giro of the Student's own Tenant** | That Tenant's Giro if accepted by bank | Missing destination, wrong Tenant, or bank rejection blocks checkout; NEVER fall back to Jubelse Giro. |
| `saas_multi_tenant` / LTS | Tenant subscription SaaS VA | Provisioned Jubelse merchant | `""` | Default Jubelse Giro | Payer is Tenant organization using official `tenants.phone`; subscription policy controls invoice/trial. |

**Saved Tenant Giro policy:** In LTS, an authorized Tenant Admin enters a BTN Giro account number; the app stores it immediately after basic local format/length, authorization, and Tenant ownership validation. There is NO account lookup/verification API, no approval status, no Owner confirmation, and no verified flag. A possible BTN account-verification feature is **future-only**. When Create/Update VA later rejects an account, preserve stored value and report the real provider response. Never assume `4012701` means invalid Giro: it explicitly says **Access Token Invalid**.

**Wire representation:** Send `currentAccountNo: ""` on default-merchant VA routes as agreed by the user and seen in the bank sample JSON. The difference between empty value and omission, and the possibility of nonempty Giro routing, remain subject to DEV/UAT evidence for each merchant. Do not silently switch to omission or clear an LTS Student destination after a provider error.

### Deployment Switch Mode and BTN readiness are separate

1. Any active Platform account may select or save `dedicated_tenant` or `saas_multi_tenant` **without requiring `BTN_PROVIDER_ENABLED`, secret credentials, merchant provisioning, or a saved Tenant Giro**. This saves **application configuration only**, not permission to transact with BTN.
2. Actual Create/Update/inquiry/payment operations must fail closed until the effective mode, merchant provisioning, provider enablement, receiver route, and an explicit operator confirmation for the installed credential fingerprint are compatible. The expected internal merchant identity is derived from mode: `dedicated_tenant` → `dedicated_merchant/BINNA_BANUA`; `saas_multi_tenant` → `platform/JUBELSE`. These labels are internal routing/audit identities, not proof of bank provisioning. `BtnPaymentReadiness` may report blockers without blocking an otherwise harmless initial mode save.
3. The Switch Mode UI is accessible to every authenticated, active account in `platform_users`; no specific owner UUID or `BTN_PLATFORM_OWNER_USER_ID` is required. Inactive accounts remain unable to access the Platform panel. The app-wide mode is configuration only; financial preflight and version checks still guard changes.
4. `dedicated_tenant` accepts any number of Tenant database rows, and **every Tenant may prepare Student VA routing using the same Binna Banua merchant**. Do NOT reintroduce `BTN_DEDICATED_TENANT_ID` as a payer eligibility gate, Tenant selector, or `count(tenants) == 1` condition.
5. Mode switching **never** changes env secrets or rewrites existing financial recipients. Active/pending/unknown VA operations, payment callbacks, checkout slots, and financial histories must retain original mode, merchant, route, and Giro version snapshots; uncertain financial activity may block the switch.
6. Mode changes require an active Platform account, version/optimistic-concurrency check, persistence/audit, and a preview showing configuration status separately from bank readiness.
7. A pending legacy `bank_accounts` record or historical migrations with missing repo files must be reviewed, but must not automatically block **mode configuration** when demonstrably unrelated to mode-changing financial state. Keep unknown payment histories and job types as blockers as appropriate.

### Critical payment-safety invariants

- All Student, Tenant, finance bill, checkout, VA, notification, and payment mappings remain strictly isolated by the original `tenant_id` even in dedicated mode with shared merchant credentials.
- LTS Student VA `currentAccountNo` must **never** default to Jubelse's account. Refuse missing or mismatched Giro routes before an outbound request.
- LTS subscription VA uses `tenants.phone` (organization); `tenants.admin_contacts` are separate personal contacts and cannot overwrite the Tenant organization number.
- Global E.164 uniqueness, a historical phone-claim registry, safe VA generation rotation, and one unambiguous payable checkout context remain in effect in **both** modes.
- A successful **Create VA** registers the VA; it does not prove a bill was paid. A successful **Status HTTP response** can still carry `paymentFlagStatus: "01"` / `Transaction Incomplete` / `paidAmount: "0.00"`.

### Dummy-only routing examples (not proof of bank settlement)

- Dedicated Student → Binna Banua merchant → `currentAccountNo: ""` → intended Giro Binna Banua.
- LTS Student → Jubelse merchant → `currentAccountNo: "32155588101"` (dummy, Tenant Giro) → intended Tenant Giro; missing/rejected means BLOCK, no fallback.
- LTS SaaS Tenant → Jubelse merchant → `currentAccountNo: ""` → intended Giro Jubelse.

**Deployment note:** A single shared repository can be cloned/deployed separately for Binna Banua and LTS, each with its own permitted merchant configuration. An actual live migration across merchants/data/domains still requires a planned cutover; changing a UI mode does not migrate bank data or switch credentials.

## 1B. Implementation progress and next phase — reports through 16 Oct 2026

**Source:** User-provided Codex implementation reports. Do not present as a direct repository/runtime audit. Recheck actual code and env state locally before changing behavior.

| Phase | State in reported local `ssb` | Key evidence / limitation |
|---|---|---|
| 03A | COMPLETED | `giggsey/libphonenumber-for-php` v9.0.41, E.164 normalizer, BTN eligibility, audit. |
| 03B.1–03B.2 | IMPLEMENTED / TESTED | Canonical identity/phone registry and PostgreSQL claims/concurrency; separate historical phone claims. |
| 03B.2.1 | COMPLETED | `tenants.phone` independent from `admin_contacts`; they represent different owners. |
| 03B.3A–03B.3C | LOCALLY ACTIVE | Four registry migrations Ran, 3 local dummy phones approved with ID region, 3 identities/claims, idempotent backfill, `PHONE_REGISTRY_WRITES_ENABLED=true` in local `ssb`; 8 isolated PostgreSQL concurrency tests passed. Staging/production not claimed active. |
| 04A–04A.1 | IMPLEMENTED | Deployment modes, audited switch preflight, encrypted Tenant Giro/versioning, pure route resolver, LTS save without verification. Legacy schema and existing queue audited. |
| 04A.2 | CODE COMPLETE | Dedicated allows multiple Tenant rows and shared Binna Banua merchant for every Tenant; 20 routing tests passed (SQLite and isolated PostgreSQL). Internal repository contract reportedly advanced to v2.3. |
| 04A.3 | CODE COMPLETE (historical report) | Switch Mode configuration was separated from payment readiness. The report's mode and single-Platform-Owner configuration are historical snapshots; current mode and readiness must be checked locally. |
| 04B.1 | **NOT RUN** | OAuth/token/RSA/HMAC/HTTP transport and mocks are next. The user confirmed local BTN env variables are populated and explicitly requested a **controlled DEV Get Access Token smoke test** after mocks pass; only the token endpoint may be exercised in that narrowly scoped test, against verified `devapi.btn.co.id`, with no VA/payment calls. Actual bank acceptance remains untested. |
| 04B.2+ | **NOT RUN** | VA lifecycle, SaaS invoices, payment inbound validation, idempotency, report/status reconciliation and bank sandbox tests are later gated phases. |

Legacy BTN/SaaS tables and migration history on local database were reported without matching source migrations (latest report observed 8 missing history entries). Do not drop/recreate, ignore, or claim those historical tables are fully implemented. Full-repository PHPStan can contain unrelated diagnostics even when scoped BTN tests pass.

## 1C. customerNo identity strategy — unresolved BTN confirmation

`customerNo` is documented with a maximum length of 14, while the BTN PIC-confirmed visible VA is a five-digit partner prefix plus a 12-digit customer suffix. The available documentation does not establish that `customerNo` must always equal the visible VA suffix. The current Liga Top Skor code derives the eligible 12-digit value from a validated phone; this behavior is preserved pending written BTN confirmation. Do not change its schema or mapping based on inference.

| Strategy | Field-limit compatibility | Identity persistence | Phone changes and history | Required BTN confirmation |
|---|---|---|---|---|
| **A. `customerNo` equals eligible 12-digit phone suffix (current code)** | Fits the documented Create `customerNo` maximum of 14; its equality to the visible 12-digit VA suffix is not established by that limit alone. | The value persists only while the payer's eligible phone remains stable. A changed phone can create a different customer/VA identity. | Reconciliation can associate the suffix with the historical phone snapshot, but phone changes require new-generation handling; preserve old VA, attempt and payment history and avoid reusing a prior number. | Confirm that BTN accepts the selected 12-digit phone-derived `customerNo`, requires it to equal the visible VA suffix, and permits a new VA generation after a phone change while the old VA/history remains. |
| **B. `customerNo` is a stable system-generated customer identifier** | A numeric identifier of at most 14 characters fits the documented maximum; the PIC-confirmed 12-digit phone-based suffix may make this incompatible with the selected VA construction. | It can persist across phone updates if the canonical payer identity remains the same; identity merges/splits still require explicit policy. | VA suffix can remain stable across phone changes only if BTN accepts that suffix independently of the phone. Historical matching benefits from stable identity but may no longer be derivable from the current phone. | Confirm that BTN permits a non-phone customer identifier and a VA suffix not derived from the payer phone, including uniqueness, reassignment and reconciliation behavior. |

Until BTN answers these questions, retain Strategy A exactly as currently implemented, with existing eligibility rejection for values that cannot safely produce the selected 12-digit number. This does not confirm BTN approval of Strategy A.

## 2. DEV API inventory and direction

**Base URL for DEV:** `https://devapi.btn.co.id`. Production host and provisioning are **not specified** by this document. `[BTN-PDF]`

| # | Method and relative path | Direction | BTN Service Code as printed | Main function | Source |
|---|---|---|---|---|---|
| 1 | `POST /snap/v1/access-token/b2b` | Liga Top Skor → BTN | `73` | B2B bearer token | p.13–14 |
| 2 | `POST /snap/v1/transfer-va/create-va` | Liga Top Skor → BTN | `27` | Register VA/amount | p.15–17 |
| 3 | `POST /snap/v1/transfer-va/inquiry-va` | Liga Top Skor → BTN | `30` | Look up registered VA data | p.18–19 |
| 4 | `POST /snap/v1/transfer-va/update-va` | Liga Top Skor → BTN | `28` | Update registered VA data/amount | p.20–22 |
| 5 | `POST /snap/v1/transfer-va/delete-va` | Liga Top Skor → BTN | `31` | Delete VA under bank contract | p.23–24 |
| 6 | `POST /snap/v1/transfer-va/report` | Liga Top Skor → BTN | `35` | Retrieve payment report | p.25–27 |
| 7 | `POST /snap/v1/transfer-va/inquiry` | BTN → **your domain** | `24` | Bank-side inquiry before payment | p.28–30 |
| 8 | `POST /snap/v1/transfer-va/payment` | BTN → **your domain** | `25` | Bank-side payment notification/request | p.31–34 |
| 9 | `POST /snap/v1/transfer-va/status` | Liga Top Skor → BTN | `25` printed; sample success `2002600` | Status of a specific payment transaction | p.35–37 |

> `[BTN-PDF]` Inbound `/inquiry` and `/payment` use `https://{Your Domain}/...` in the document. They are **not** outbound calls from Laravel to BTN. The exact accessible callback host, auth validation, network requirements and replay/retry/ack SLA remain `[UNCONFIRMED]` unless separately contracted. All paths above are logical documented routes; implement registered public callback URLs only after BTN coordination.

## 3. Security, authentication, headers

### 3.1 B2B access token — pp.9, 11, 13–14 `[BTN-PDF]`

- Mandatory token headers: `X-TIMESTAMP`, `X-CLIENT-KEY` (OAuth ID), `X-SIGNATURE` (Base64), `Origin` (your registered domain).
- Signing input **exactly**: `X-CLIENT-KEY + "|" + X-TIMESTAMP`.
- `X-SIGNATURE = SHA256withRSA(stringToSign, partnerPrivateKey)`; RSA key pair length **2048 bit** (p.7).
- JSON body required: `{"grantType":"client_credentials"}`; `additionalInfo` JSON object optional.
- Response includes `responseCode`, `responseMessage`, `accessToken`, `tokenType`, `expiresIn`, `additionalInfo`. Sample success `2007300`, error `4017300` (p.14). `expiresIn` example `"900"` = 15 minutes.
- Store token server-side/cache with safety margin, do not fetch a new token per page view and do not expose it to client.

### 3.2 Token-based service signature — pp.9–12, 49–51 `[BTN-PDF]`

```
bodyHash    = lowercase(hex(SHA256(minify(exactRequestBodyJSON)))
stringToSign = HTTPMethod + ":" + EndpointUrl + ":" + AccessToken + ":" + bodyHash + ":" + X-TIMESTAMP
X-SIGNATURE = base64(HMAC-SHA512(stringToSign, API_SECRET))
```

- The **path** in `stringToSign` must match the endpoint path used, not an unrelated URL or example balance-inquiry path.
- Sign a canonical/minified representation identical to the outbound body that is sent. Preserve fields and important whitespace within JSON string values (e.g., BTN's left-pad spaces).
- Document describes `X-PARTNER-ID` = API Key ID; API Secret is the HMAC key (p.8).
- Service headers: `Content-Type: application/json`, `X-TIMESTAMP`, `X-SIGNATURE`, `X-PARTNER-ID`, `X-EXTERNAL-ID`, `CHANNEL-ID`, `Origin`; `Authorization: Bearer <token>` is listed as optional in the table while used by the token-based scheme—confirm exact behavior with DEV instead of silently assuming tokenless.
- `X-EXTERNAL-ID`: max **16 alphanumeric characters**, no special characters, **unique per request** (p.11). Conflict if duplicated per day is suggested by the response-code table; enforce uniqueness per request and avoid repeated identifiers across retries without controlled provider semantics. Generate without collision under concurrency. Do not reuse on distinct calls. Scope of uniqueness at provider needs verification; safest generation is unique per day across all Liga Top Skor operations.
- `CHANNEL-ID`: exactly **5 numeric digits**, preserve leading zeros as a **string**.
- `X-TIMESTAMP`: ISO-8601 WIB e.g. `2026-10-15T15:00:00+07:00` with no milliseconds. Document specifies WIB GMT+7, real time, tolerance **2 minutes (120 s)** (p.10); its wording uses a plus sign, so do not claim a strict two-sided window until BTN confirms. Synchronize server clock.
- `Origin`: registered/expected domain; do not confuse it with the `Host` or `Authorization` header.

### 3.3 Credential mapping (identifiers only, never values)

| ENV name provided by owner | Intended purpose / care |
|---|---|
| `BTN_BASE_URL` | DEV/production base hostname; whitelist/configure per environment. |
| `BTN_INSTITUTION_CODE` | Institution code as provisioned; compare with approved 5-digit prefix, do not assume interchangeability. |
| `BTN_OAUTH_ID` | Token `X-CLIENT-KEY`. |
| `BTN_API_KEY` | Non-token `X-PARTNER-ID`. |
| `BTN_API_SECRET` | HMAC secret for non-token service signatures. |
| `BTN_PUBLIC_KEY_PATH` | Clarify whether this points to *our* registered RSA public key or bank public key; do not use blindly. |
| `BTN_PRIVATE_KEY_PATH` | Registered RSA private key for token signing; secure server path, not tracked in Git. |
| `BTN_ORIGIN` | Registered Origin. |
| `BTN_CHANNEL_ID` | Five-digit channel ID represented as string. |
| `BTN_PARTNER_SERVICE_ID` | Institution/prefix-related value; formatting follows bank contract. Not a tenant database PK. |

Never print any environment value, key material, signed payload containing secrets or access token.

## 4. Create VA contract — pp.15–17 `[BTN-PDF]`

`POST /snap/v1/transfer-va/create-va` — documented service code `27`, sample success `2002700`.

| JSON path | Req. | Type | Character length in request definition | Meaning/Liga Top Skor mapping |
|---|---|---|---:|---|
| `partnerServiceId` | M | string | 8 | Bank + institution code; LEFT-PAD SPACES. Five numeric prefix confirmed separately by PIC. |
| `customerNo` | M | string | 14 | Customer identifier; chosen Liga Top Skor 12-digit phone representation. |
| `virtualAccountNo` | M | string | 19 | VA field; selected visible numeric VA 17 digits, API padding needs DEV confirmation. |
| `virtualAccountName` | M | string | 30 | Student/Tenant payer display name. |
| `trxId` | M | string | 19 | Unique transaction ID; **not** assumed to equal invoice UUID. |
| `totalAmount` | M | object | — | Amount object. |
| `totalAmount.value` | M | string | 21 | Invoice/checkout amount, decimal-string convention. |
| `totalAmount.currency` | M | string | 3 | `IDR`. |
| `virtualAccountTrxType` | M | string | 1 | Type: full/partial; sample `F`; partial behavior requires BTN agreement. |
| `expiredDate` | O | string | 25 | Expiry; sample blank. Actual accepted format/semantics need DEV verification. |
| `additionalInfo` | O | object | — | Optional attributes. |
| `additionalInfo.description` | O | string | 60 | Description. |
| `additionalInfo.payment` | O | string | 40 | Payment type. |
| `additionalInfo.paymentCode` | O | string | 11 | Code payment type. |
| `additionalInfo.currentAccountNo` | O | string | 16 | **Nomor Giro Tujuan**; do not infer free multi-tenant routing from the existence of this field. |

### `additionalInfo.paymentCode`: optional in PDF; BTN PIC specifies an empty string for Create VA

`[BTN-PDF]` defines `additionalInfo.paymentCode` as optional, String, maximum 11 characters (pp.15–17). On 17 October 2026, the first approved Create VA request to BTN DEV for the dummy invoice above was rejected with HTTP `400`, responseCode `4002702`, and responseMessage `Invalid Mandatory Field additionalInfo paymentCode`. That request omitted the field; the invoice remained unpaid and no successful VA was recorded. The operator then received a direct BTN PIC instruction for this Create VA flow: send `paymentCode` as the empty string `""`. This is a confirmed wire value for the reported merchant flow, not a generated payment category code and not a change to the PDF's optional marker. No DEV retry with the empty-string field has yet been reported.

The persisted snapshot of that rejected operation remains unchanged: `additionalInfo` was an object with `description`, `payment`, and `currentAccountNo: ""`; `paymentCode` was absent and no null fields were present. The request fields had the expected data shapes and lengths: 12-digit `customerNo`, 17-digit numeric visible VA after removing BTN wire padding, 19-digit `trxId`, string `totalAmount.value`, and `IDR` currency. The lifecycle's dedicated route still supplies empty `currentAccountNo` in Dedicated mode. New Liga Top Skor Create VA payloads now include `paymentCode: ""` per the BTN PIC instruction.

Liga Top Skor serializes `paymentCode` as the PIC-confirmed empty string for Create VA. The general request factory still accepts explicit strings up to 11 characters and omits null values; the lifecycle does not derive this field from a bill type, payment method, `trxId`, or fallback code. The request factory serializes one JSON body, computes the HMAC from those serialized bytes, and the HTTP client transmits those same bytes. This Create-specific instruction does not change Update VA payloads.

The KDMP repository is not an authoritative source for a Liga Top Skor/BTN code. Its `PaymentGatewayService::buildMetadata()` maps KDMP business transaction classes to `001` (savings), `002` (loan), `003` (order), and `004` (program). `BtnVaProvider` reads that caller-supplied metadata and falls back to hard-coded `000` when absent; the Create VA test asserting `001` uses a mocked BTN response. These are KDMP's internal category values, not verified BTN provisioning values. The sample `330088` elsewhere in this contract is an example only. Do not copy any of them into Liga Top Skor without BTN confirmation.

Liga Top Skor has no `payment_code` field or verified mapping in its payment model. `payment_methods.code` represents generic application methods (such as `va`), and `bill_types.code` is an application-owned bill-type code; neither is forwarded as BTN `paymentCode`. The confirmed empty string is used instead for Create VA.

After a definite rejected Create, a future separately authorized attempt may reuse the same persistent VA account only with a **new idempotency key**, new transaction/correlation identifiers, and no unresolved operation for that payer. The rejected operation and its request/response remain stored. Repeating the original idempotency key is blocked; `prepared`, `sending`, or `unknown` operations remain blocked pending reconciliation. This retry eligibility does not authorize an automatic retry or prove the next payload will be accepted.

**Response:** `responseCode`, `responseMessage`, object `virtualAccountData` containing echoes of VA identity, `trxId`, amount, type, optional expiry/additionalInfo (pp.16–17). Response `virtualAccountName` length printed as 40 while request length is 30. Check `responseCode` and response identity and amounts, not only HTTP 200.

**Safe illustrative request (dummy-only; spaces deliberately not finalized):**

```json
{
  "partnerServiceId": "   93333",
  "customerNo": "081234567890",
  "virtualAccountNo": "  93333081234567890",
  "virtualAccountName": "SISWA CONTOH",
  "trxId": "LTS2026101500000001",
  "totalAmount": { "value": "200000.00", "currency": "IDR" },
  "virtualAccountTrxType": "F",
  "expiredDate": "",
  "additionalInfo": {
    "description": "SPP Oktober 2026",
    "currentAccountNo": ""
  }
}
```

**Important:** In the example, `partnerServiceId` has **three** leading spaces to reach 8 chars and `virtualAccountNo` has **two** to reach 19 chars. The printed PDF's sample spacing is inconsistent with field-length tables; the example is **not approved production wire format** until the BTN DEV endpoint confirms it. The empty `currentAccountNo` is the chosen **bank-default route** intent under a properly provisioned credential per `[BTN-SENIOR]`; it is **prohibited for LTS student→Tenant routing** and not proof that multiple tenant giro destinations are provisioned.

## 5. Inquiry VA contract — pp.18–19 `[BTN-PDF]`

`POST /snap/v1/transfer-va/inquiry-va`, service code `30`, sample success `2003000`.

**All mandatory:** `partnerServiceId` string 8 (left-pad spaces), `customerNo` string 14, `virtualAccountNo` string 19, `trxId` string 19.

**Response:** `responseCode`, `responseMessage`, `virtualAccountData` with VA identity, name, `trxId`, `totalAmount.{value,currency}`, `virtualAccountTrxType`, `expiredDate`, `paymentDate`, additionalInfo, and sample `paidBill` (`paidBill` is in sample; not clearly listed in response-definition table).

Use to inspect a specific VA; **does not automatically prove all network-timeout create outcomes**. If not conclusive, keep operation `unknown/requires_reconciliation` and seek provider-approved recovery process.

## 6. Update VA contract — pp.20–22 `[BTN-PDF]`

`POST /snap/v1/transfer-va/update-va`, service code `28`, sample success `2002800`.

**Mandatory fields and lengths:** same Create VA core fields: `partnerServiceId` 8, `customerNo` 14, `virtualAccountNo` 19, `virtualAccountName` 30, `trxId` 19, `totalAmount` object / `value` 21 / `currency` 3, `virtualAccountTrxType` 1.

**Optional:** `expiredDate` 25, `additionalInfo.description` 60, `.payment` 40, `.paymentCode` 11, `.currentAccountNo` 16.

**Response:** `responseCode`, `responseMessage`, `virtualAccountData` echo. PDF sample uses **same `trxId` as Create**, while amount and name are updated. This example **does not guarantee** a new `trxId` is forbidden or that Update can change `virtualAccountNo/customerNo`. Any phone change that alters visible VA requires safe replacement procedure unless explicitly approved by BTN.

`[BTN-PIC — operator-reported]` Update VA is intended to redirect the transaction reference to another selected invoice while retaining the payer VA number. For that explicit checkout action, Liga Top Skor submits the target invoice amount/description and a new `trxId`; local linkage changes only after the successful Update response is validated. The PDF sample reuses `trxId`, but does not define this invoice-redirect use case. Liga Top Skor blocks Update if the previous checkout has an unresolved provider operation/payment event, or if the old invoice is paid/cancelled/has a posted payment. A late callback with the old `trxId` is preserved for reconciliation, never silently attached to the new invoice.

## 7. Delete VA contract — pp.23–24 `[BTN-PDF]`

`POST /snap/v1/transfer-va/delete-va`, service code `31`, sample success `2003100`.

**Mandatory:** `partnerServiceId` string 8, `customerNo` string 14, `virtualAccountNo` string 19, `trxId` string 19. Response includes `responseCode`, `responseMessage`, `virtualAccountData` identity and `trxId`.

`[UNCONFIRMED]` Whether Delete immediately blocks late transfers, whether callback/report may arrive later, old phone number claim release window, and whether Create-new-before-Delete-old is permitted.

Never delete local historical VA, attempts, payment operations or bank notifications because bank Delete succeeded.

## 8. Report VA contract — pp.25–27 `[BTN-PDF]`

`POST /snap/v1/transfer-va/report`, service code `35`, sample success `2003500`.

**Request:** `partnerServiceId` string 8 mandatory; `startDate` string 10 optional (`yyyy-MM-dd`); `endDate` string 10 optional (`yyyy-MM-dd`).

**Response:** `responseCode`, `responseMessage`, `additionalInfo` with `partnerServiceId`, `referenceNo`, `startDate`, `endDate`; array `virtualAccountData` with `partnerServiceId`, `customerNo`, `virtualAccountNo`, `virtualAccountName`, `trxDateTime`, `totalAmount.{value,currency}`, **`paidBills`** (plural). Sample shows **multiple transactions against the same VA** with different times and paid amounts. Use reconciliation per transaction, not just one status per VA.

Report response fields sometimes use narrower/different partnerServiceId lengths than other operations; normalize only after confirmation of data semantics. API pagination, size and time-window limits are `[UNCONFIRMED]`.

## 9. Transfer VA Inquiry — inbound BTN → Liga Top Skor — pp.28–30 `[BTN-PDF]`

`POST https://{Your Domain}/snap/v1/transfer-va/inquiry`, service code `24`, sample response code `2002400`.

**Request fields:**

| Field | Req. | Type / len in definition | Note |
|---|---|---|---|
| `partnerServiceId` | M | string 8 | left-pad spaces |
| `customerNo` | M | string 15 | larger than Create definition |
| `virtualAccountNo` | M | string 24 | larger than Create definition |
| `trxDateInit` | O | string 19 | PDF description says transaction unique, but sample is timestamp; **contradiction** |
| `channelCode` | O | string 4 | sample shown numeric |
| `language` | O | string 2 | language |
| `sourceBankCode` | O | string 3 | source bank |
| `inquiryRequestId` | M | string 12 | inquiry request ID; sample contains punctuation |
| `additionalIfo` | O | string, no length | PDF request definition typo; sample uses `additionalInfo: {}` object |

**Response outline:** `responseCode`, `responseMessage`, `virtualAccountData` (described in table as array yet sample is object); `inquiryStatus`, `inquiryReason.{english,indonesia}`, VA identity, `inquiryRequestId`, `subCompany`, `billDetails[]` (billName, code, subcompany, billAmount), amount, possible `feeAmount`, `additionalInfo`. Amount/fee and `virtualAccountTrxType` sample should not be translated into Liga Top Skor rules without BTN validation.

**Liga Top Skor handler:** validate bank-approved inbound authentication; locate unique VA generation + current provider-payable checkout context; verify merchant/payee/tenant; answer synchronously as required by final inbound contract. Never expose other tenant invoice data.

## 10. Transfer VA Payment — inbound BTN → Liga Top Skor — pp.31–34 `[BTN-PDF]`

`POST https://{Your Domain}/snap/v1/transfer-va/payment`, service code `25`, sample success `2002500`.

**Request fields:**

| Field | Req. | Type / len in definition | Note |
|---|---|---|---|
| `partnerServiceId` | M | string 8 | left-pad spaces |
| `customerNo` | M | string 15 | customer identity |
| `virtualAccountNo` | M | string 24 | VA identity |
| `trxId` | **C** | string 19 | mandatory when payment flow was initiated through **Create VA** |
| `paymentRequestId` | M | string 12 | described as same as inquiryRequestId |
| `channelCode` | O | string 4 | sample is numeric |
| `hashedSourceAccountNo` | O | string 19 | bank-side masked/hashed payer source account |
| `sourceBankCode` | O | string 3 | bank code |
| `paidAmount` | O object | nested `value` M string 15, `currency` M string 4 | amount paid when provided |
| `totalAmount` | O object | nested `value` M string 15, `currency` M string 4 | total amount when provided |
| `trxDateTime` | O | string 10 | document sample is full ISO timestamp => **length conflict** |
| `referenceNo` | O | string 16 | example may exceed declared length |
| `journalNum` | O | string 6 | sample appears 7 chars => **length conflict** |
| `flagAdvise` | O | string 1 | default `N` |
| `billDetails` | O | array | bill details |
| `freeTexts` | O | array | ancillary text |
| `additionalInfo` | O | object | ancillary information |

**Response outline:** `responseCode`, `responseMessage`, `virtualAccountData` with `paymentFlagStatus`, `paymentFlagReason`, VA identity, `paymentRequestId`, paid/total amounts, reference/journal details, billDetails, etc. Sample success has `paymentFlagStatus = "00"`.

**Important:** The input request is **not the same as an already-settled invoice**. Only a validated, durable, idempotent bank event may change Liga Top Skor payment ledger. `paymentFlagStatus` is in the **response/sample**, not a required incoming request field. Do not assume BTN sends a dedicated unique webhook event ID or a signature format that the PDF has not fully established. Use confirmed reference fields and replay rules from onboarding/testing before exposing inbound endpoint publicly.

## 11. Transfer VA Status — outbound Liga Top Skor → BTN — pp.35–37 `[BTN-PDF]`

`POST /snap/v1/transfer-va/status`.

**Request mandatory:** `partnerServiceId` string 8, `customerNo` string 15, `virtualAccountNo` string 24, **`inquiryRequestId` string 12**. **Optional:** `paymentRequestId` string 12 and `additionalInfo` object.

**Response:** `responseCode`, `responseMessage`, `virtualAccountData` with inquiry/payment request IDs, paid/total amounts, transactionDate, referenceNo, `paymentFlagStatus`, `paymentFlagReason`, billDetails/freeTexts. Sample `paymentFlagStatus = "01"` is associated with transaction incomplete, but build a status mapper only from validated contract, not by guessing every code.

**Contradiction:** heading lists service code `25` while sample normal response is `2002600`, suggesting `26`. This is a **PDF mismatch**, not permission to silently alter service codes. This endpoint is for **specific payment status**, not universal Create VA reconciliation.

## 12. Response/error classification — Section C, pp.38–39 `[BTN-PDF]`

**Format:** `HTTP status (3 digits) + service code (2 digits) + case code (2 digits)`. The examples are service-specific and may conflict with tables; never invent codes for a recipient Giro failure.

| HTTP / case | PDF responseMessage | Meaning / implementation rule |
|---|---|---|
| `200XX00` | `Successful` | API request succeeded, **not** automatic proof of paid invoice. |
| `400XX00` | `Parsing Error` | Generic request/JSON parsing error. |
| `400XX01` | `Invalid Field Format` | Wrong field format. |
| `400XX02` | `Missing Wajib Field` | Missing mandatory field. |
| `401XX00` | `Unauthorized. [reason]` | Authentication/authorization/signature failure. |
| `401XX01` | `Invalid Token (B2B)` | Missing/invalid/expired B2B token. |
| `401XX02` | `Invalid Customer Token` | Customer token rejected. |
| `401XX03` | `Token Not Found (B2B)` | B2B token not found. |
| `403XX00` | `Transaction Expired` | Expired transaction. |
| `403XX02` | `Exceeds Transaction Amount Limit` | Amount above limit. |
| `403XX04` | `Activity Count Limit Exceeded` | Request-frequency/transaction activity limit. |
| `403XX05` | `Do Not Honor` | Account/user non-normal, e.g. frozen. |
| `403XX09` | `Dormant Account` | Dormant account. |
| `403XX10` | `Need To Set Token Limit` | Token limit must be set. |
| `403XX14` | `Insufficient Funds` | Insufficient funds. |
| `403XX15` | `Transaction Not Permitted` | Disallowed transaction. |
| `403XX16` | `Suspend Transaction` | Suspended transaction. |
| `403XX17` | `Token Limit Exceeded` | Token limit exceeded. |
| `403XX18` | `Inactive Card/Account/Customer` | Inactive card/account/customer. |
| `403XX21` | `Set Limit Not Allowed` | Limit change not permitted. |
| `403XX22` | `Token Limit Invalid` | Invalid token limit. |
| `404XX00` | `Invalid Transaction Status` | Invalid transaction state. |
| `404XX01` | `Transaction Not Found` | Transaction not found. |
| `404XX02` | `Invalid Routing` | Routing invalid. |
| `404XX03` | `Bank Not Supported By Switch` | Unsupported bank. |
| `404XX04` | `Transaction Cancelled` | Cancelled transaction. |
| `404XX07` | `Journey Not Found` | Journey/ID not found. |
| `404XX11` | `Invalid Card/Account/Customer [info]/Virtual Account` | Generic invalid account/customer/VA; NOT specific proof of a wrong Giro unless provider details confirm. |
| `404XX12` | `Invalid Bill/Virtual Account [Reason]` | Bill/VA invalid or blocked. |
| `404XX13` | `Invalid Amount` | Amount mismatch. |
| `404XX14` | `Paid Bill` | Bill already paid. |
| `404XX16` | `Partner Not Found` | Unknown partner. |
| `404XX19` | `Invalid Bill/Virtual Account` | Invalid/expired bill/VA (per PDF description). |
| `409XX00` | `Conflict` | Includes X-EXTERNAL-ID conflict. |
| `409XX01` | `Duplicate partnerReferenceNo` | Duplicate partner reference. |
| `500XX00` | `General Error` | General server problem. |
| `500XX01` | `Internal Server Error` | Internal provider error. |
| `500XX02` | `External Server Error` | External/upstream server failure. |

**Examples by operation:** token success/error `2007300` / `4017300` (`Unauthorized Signature`); Create `2002700` / `4012701`; Inquiry VA `2003000` / `4013001`; Update `2002800` / `4012801`; Delete `2003100` / `4013101`; Report `2003500` / `4013501`; inbound Inquiry `2002400` / `4012401`; inbound Payment `2002500` / `4012501`; Status **sample** `2002600` / `4012601` despite heading **Service Code 25**. The negative samples saying `Access Token Invalid` are **auth failures**, not bank-account verification.

**Outcome handling:** Distinguish `accepted`, `rejected`, `unknown` (timeout/network reset/ambiguous provider operation), and bank-payment confirmation. For financial mutations, do not retry blind or mark invoice paid merely because the HTTP status or `responseCode` is `200..`. Return and audit sanitized provider error, preserve original merchant+route snapshot and trace/reconcile ambiguous attempts.

## 13. Known specification inconsistencies / DO NOT SILENTLY RECONCILE

1. **Merchant prefix / padding:** selected numeric VA is **17 digits** (PIC: 5-digit prefix + 12-digit payer phone suffix). Create fields specify `partnerServiceId` max8 and `virtualAccountNo` max19; inbound Inquiry/Payment use 8/24; Status 8/24 request and 8/22 response. The sample's leading spaces vary, including Delete request without the response's padding. Preserve exact strings and test BTN DEV.
2. **Create/Update name length:** `virtualAccountName` request 30, response 40. Never validate inbound response with the request's limit.
3. **Update `trxId`:** PDF Create and Update examples repeat the same ID, but this does NOT prove whether reusing/replacing `trxId` is required; `trxId` is conditional on inbound Payment if started via Create.
4. **Inquiry VA `paidBill`:** sample includes `paidBill: "0"` but response definition lacks the field; **Report uses `paidBills`** as payment amount, not assumed count.
5. **Report request/response:** request `partnerServiceId` len8, response additionalInfo/records len5; sample request uses different dates/merchant than sample response; table prints `Currency` vs JSON `currency`; example formula text uses service 14 while endpoint service35.
6. **Status service code mismatch:** printed 25 vs example success/error `2002600`/`4012601` implying 26. The response can say **Transaction Incomplete** (`paymentFlagStatus="01"`, `paidAmount.value="0.00"`) despite response success.
7. **Inbound Inquiry fields:** `additionalIfo` is misspelled `String` in request definition while JSON sample uses `additionalInfo: {}`. The response definition says `virtualAccountData` array but sample uses an object; `inquiryStatus` appears twice with different lengths. `trxDateInit` example is ISO8601 longer than max19; `billCode`/bill details and `virtualAccountTrxType="1"` differ from Create/Update `"F"` samples.
8. **Inbound Payment field lengths:** PDF examples exceed declared maxima for `paymentRequestId`, `trxDateTime`, `referenceNo`, and `journalNum`. The example response text has malformed JSON (a missing comma after virtualAccountNo and a trailing comma in billDetails); do not copy it verbatim as a parseable fixture. Response-code formula in text uses service14 though example/heading use 25.
9. **Different full/partial codes:** outbound Create/Update example `virtualAccountTrxType="F"`, inbound Inquiry sample `"1"`. Mapping needs bank clarification.
10. **Headers & cryptography:** header `Authorization` marked O yet token-based HMAC method uses AccessToken. D.2 shows additional RSA no-token signature variant; do not infer it is used for ordinary token-based VA operations without confirmation. The PDF shows **third-party crypto generators for illustration only**; NEVER paste real private keys, API secrets, or bearer tokens into public tools.
11. **Inbound signature verification:** Authentication, expected credentials/public key, direction of signing, IP allowlist or mTLS, retries, ACK/replay semantics of bank-initiated `/inquiry` and `/payment` are not fully established by copied request/response bodies. DO NOT expose an unauthenticated payment-confirmation path.
12. **Bank-side Giro routing:** `currentAccountNo` is optional max16; bank senior explained provisioned default receiver and intended LTS per-Tenant Gio routing. Exact empty vs omitted handling and cross-tenant destination authorization remain subject to merchant-specific DEV/UAT. No API account lookup is required for current save behavior.
13. **VA lifecycle:** Unknown semantics include whether Update can renumber VA, accepted `expiredDate` format, safe Delete/old VA late-payment handling, how a persistent VA maps to sequential invoices, and whether Report/Status fully resolve ambiguous Create/Update timeouts.
14. **Response-code specificity:** Do not assume every 404 account error proves a Tenant Giro is invalid, or every 200 endpoint response proves final payment or bank settlement.

## 14. Liga Top Skor database & payment integration mapping (design, not repository facts)

| Concept | Existing/new approach | Responsibilities |
|---|---|---|
| `tenants` / `students` / other phone-bearing records | `[REPO-VERIFY]` inspect | Payer profiles; normalize same identity vs distinct owners. |
| `canonical_identities` + `identity_phones` | `[CODEX-REPORT]` created and locally activated in Phase 03B.3C; staging/production not asserted | E.164 claim registry and guarded Eloquent writer; unconditional unique `phone_e164` across historical/active claims, completed local backfill for 3 source records and enabled local flag. SQL bulk writes still require protection at deployment cutover. |
| `tenant_btn_giro_destinations` and versions | `[CODEX-REPORT]` implemented Phase 04A, confirm code | **LTS Tenant student-fee receiving accounts ONLY**. No Owner-input account in either mode and no Tenant-input account in dedicated mode. Tenant Giro is persisted immediately without lookup/approval/verification; apply normal local field and permission validation, encrypt/mask and control access. Optional self-check is future-only and not built. |
| Deployment-derived merchant identity and `BtnPaymentRouteResolver` | `[REPO-VERIFIED]` Phase 04B.2D: identity is derived from deployment mode; one credential set is used per deployment | Dedicated → `dedicated_merchant/BINNA_BANUA`; SaaS Multi Tenant → `platform/JUBELSE`. No `BTN_CREDENTIAL_OWNER_*` environment variables or second credential profile. A Platform operator confirms that the installed credentials belong to the intended deployment merchant; only a non-reversible credential fingerprint, mode, actor, and time are recorded. This confirmation is not bank verification. Historical merchant snapshot columns stay immutable. |
| `btn_virtual_accounts` | `[PROPOSAL]` | Persistent versioned VA per Student or Tenant payer/merchant; historical generations retained. |
| `btn_checkout_slots` | `[PROPOSAL]` | At most one payable attempt context per VA; idle has no attempt. |
| `finance_bills` / `finance_payment_attempts` / `finance_payments` | `[REPO-VERIFY]` expected existing | Student billing; retain manual/offline semantics. |
| Subscription plan/price/subscription/invoice/attempt/payment tables | `[PROPOSAL]` | **LTS multi-tenant mode only:** Tenant bills to Owner; pricing, monthly/yearly, trial custom incl calendar months, selected/all assignment, override, separate payments. Dedicated mode grants free service and does not generate payable invoices or Tenant subscription VA. |
| Provider API operations/notifications/reconciliation | `[PROPOSAL]` | Diagnostic status, bank event storage, bank reconciliation, idempotency, no secret logging. |

**Phone change:** use the completed local Phone Registry where active, validating E.164 globally; reserve new number; inspect active checkout/in-flight provider operations; safely provision new VA generation only when bank contract supports chosen sequence; atomically switch current VA; preserve old claim, VA, payments/callback mapping. Do not silently use Update VA for renumbering.

**Student flow (both modes):** Admin creates existing finance bill → Student initiates checkout → Laravel determines Student/Tenant/merchant and **mode-specific receiving-account route** server-side (dedicated: bank default; LTS: non-empty saved Tenant Giro) → reuse existing VA or provision once → perform safe Update only when previous checkout is no longer payable/in-flight → PWA displays confirmed VA → authenticated/idempotent BTN inquiry/payment → student ledger records payment → Report/Status reconciliation; `paid` not automatically `settled`.

**Subscription flow (LTS mode ONLY):** Owner creates Tenant subscription invoice → Tenant clicks Pay → Laravel uses Tenant payer VA (from **`tenants.phone`**) and **Jubelse merchant default account**, so `currentAccountNo` is explicitly `""` by the intended default-Giro payload (subject to DEV acceptance) → BTN notification → separate subscription ledger. Dedicated mode is free; no payable subscription invoice or Tenant payer VA. Owner does not have payer VA in either mode.

**Client-side trust:** Student PWA must never specify `merchant_id`, `tenant_id`, target bank account, another student's VA, or provider credentials. Readback pending attempt must avoid extra Create. Old pending attempt not marked failed merely by navigation. Ensure one VA's payable slot is unambiguous.

## 15. How AI agents should use this reference

- **Phase 03A (phone foundations):** use **only** sections 1 (phone decisions), 13 (no made-up mapping), and 14 (phone-change safety context). No API calls, no migration or registry cutover. Package normalizer + separate strict BTN customerNo eligibility + read-only audit + tests.
- **Phase 03B (phone registry):** registry/cutover were completed in local development through 03B.3C per Codex report; no claims about other environments. Inspect actual code; do not assume report alone proves deployed state. Use strong DB uniqueness and staged rollout.
- **Deployment-mode phase:** Section 1A is required. The Phase 04A.3 local mode snapshot is historical; current mode must be read from the runtime database. Active Platform accounts can configure the global mode independently of bank readiness; actual provider operations require correct provisioned credentials.
- **Provider phase:** sections 1A–13 + actual repository findings. If a requirement is `[UNCONFIRMED]`, implement a feature flag or explicit blocker, not a guessed contract.
- **Before each implementation:** report exact scope, files changed, tests executed, unverified assumptions and whether network calls were made.
- **Do not rewrite existing Finance, modify production data, invent API success, turn timeout into `failed`, create fictional callbacks, or claim money settled based only on a successful Create VA.**

## 16. Test/acceptance checklist by feature phase

**Phone:** Indonesian 08 / 62 / +62 equivalence; explicit international region; +1 and +44; formatting noise; invalid/impossible input; equivalent country phone collision; distinct identity protection; mirrored same identity; concurrent claims; international numbers not forced into BTN 12 digit; unchanged database during audit.

**BTN client:** deterministic RSA/HMAC test vectors; token caching/expiry; signature JSON bytes identical to sent bytes; correct headers/lengths/timezone; redacted logs; mock timeout/401/409/5xx; `currentAccountNo` rejection; `X-EXTERNAL-ID` collisions and retry semantics.

**Checkout:** Create once; re-open PWA reuse; no double attempt from rapid clicks; single VA payable slot; controlled Update across bills; unknown outcome blocks risky switching; phone replacement generational history.

**Inbound:** invalid auth; duplicate/out-of-order/cross-tenant callbacks; wrong amount/currency; callback for retired VA; incomplete provider reference; transaction status/reconciliation exception; atomic payment+invoice update; offline payment regression.

**Subscription:** LTS only: Tenant pays subscription VA to Jubelse bank-default account; dedicated Binna Banua is free and no payable SaaS invoice/VA. Trial duration days/months incl 6–7 calendar months; monthly/yearly price snapshots; bulk selected/all assignment and tenant overrides; one primary active subscription.

## 17. Questions for BTN before activating financial flows

1. For **LTS/Jubelse** credentials, can Create/Update VA route student payments to **different saved Tenant Giro accounts** through nonblank `currentAccountNo`? Which bank/account types and provisioning steps are authorized? (Default credential receiver Binna Banua/Jubelse per user-reported BTN senior clarification; distinguish this from dynamic routing.)
2. Exact wire-level padding/serialization for the selected 17-digit numeric VA and 5-digit prefix across Create, Inquiry, Update, inbound Inquiry/Payment, Status and Report?
3. Does Update VA only change amount/name/expiry/account, or can it renumber `customerNo`/`virtualAccountNo`? If not, can Create-new precede Delete-old safely?
4. What happens to transfers and notifications sent to old VA after Delete or replacement, and when may old phone numbers be reused?
5. What is the provider-approved process for unknown Create/Update due to timeout? Does Inquiry VA give definitive registered state?
6. Exactly how are inbound Inquiry/Payment authenticated, acknowledged, retried and deduplicated? Which references are stable?
7. For a payment already in flight when BTN Update redirects the reference, does BTN reject, complete against the old reference, or report the new reference? Confirm the operational recovery/reconciliation procedure for a late old-reference callback.
8. Accepted `expiredDate` formats, full/partial rules, mismatch behavior, Report limits, actual settlement and fee/reconciliation capabilities?

**Status:** These questions are operational blockers only for affected bank-dependent features. Mode config, user interface with safe disabled operations, E.164 registry/code integration, and account storage may proceed independently.

## 18. Implementation evidence — most recent user-provided Codex reports

- `[CODEX-REPORT]` Phone Registry Phase 03A–03B.3C was activated in **local development only** with `PHONE_REGISTRY_WRITES_ENABLED=true`, 3 valid Indonesian dummy phones, and isolated PostgreSQL concurrent claim tests. Staging/production activation not asserted.
- `[CODEX-REPORT]` Phase 04A implemented global mode setting, audit, encrypted Tenant Giro destination/version snapshots, Platform Owner UI, policy/resolver, and separate payment-readiness diagnostics. No external BTN request made.
- `[CODEX-REPORT]` Phase 04A.2 **allows any number of dedicated-mode Tenant rows and all Tenant Student VA routes via the same Binna Banua credential**, with `currentAccountNo = ""`; protects student/invoice Tenant identity. Subscription payable VA disabled for all dedicated Tenant rows. 20 tests / 81 assertions passed in both isolated PostgreSQL and SQLite runs.
- `[CODEX-REPORT; HISTORICAL]` Phase 04A.3 separated **saving mode** from **payment readiness**. The mode value, readiness, and single-user access setup in that report are time-bound snapshots, not current runtime facts. The requirement for one configured Platform Owner has since been superseded; any active Platform account may switch mode.
- `[CODEX-REPORT]` Legacy BTN/SaaS migrations in local DB have migration-history discrepancies (8 entries without current files per last Phase04A.3 audit); preserve and investigate separately. Do not `migrate:fresh` to paper over them.
- `[NOT IMPLEMENTED]` Real BTN HTTP transport, token retrieval against BTN DEV, Create/Update/Delete/Inquiry/Status/Report VA, bank inbound callback, and payable SaaS subscription processing. Do not call any API without the later approved DEV/UAT phase.

**Treat repository code, current DB snapshot, actual active mode and provider configuration as source of truth over report summaries.** Do not read/expose secrets to write documentation.

## 19. Dual-mode acceptance tests — before financial GO-LIVE

1. `dedicated_tenant` accepts **2+ Tenant records**; every valid Tenant can route a matching Student finance bill using Binna Banua credential-default `currentAccountNo: ""`; original `tenant_id` persists in invoice, VA and payment reference and cannot be forged.
2. All dedicated Tenant SaaS access is free: no payable subscription invoice, no Tenant SaaS VA, no late-payment lock; no Tenant Giro form or default owner-account input is required.
3. LTS Student A from Tenant A uses Tenant A's saved BTN Giro in nonblank `currentAccountNo`; refuses missing Giro, Tenant B's Giro, misconfigured merchant, bank rejection or dynamic-routing failure without fallback to Jubelse's default.
4. LTS Tenant subscription VA uses organization's `tenants.phone`, Jubelse merchant default Giro, and `currentAccountNo: ""`; no Owner payable VA.
5. Mode setting can be saved without enabled BTN provider or merchant metadata, but payment operations are blocked until readiness. Any active Platform account may switch; no single-user UUID setting is required. Secrets are never changed by UI.
6. An unsafe switch with in-flight VA, payment callbacks, unclear finance history or unknown queued financial operations is blocked. Historical route/merchant/currentAccountNo snapshots never change.
7. Create/Update request fields and success/error DTOs match **PDF Section B.2**, including 30-vs-40 character VA name differences and bank-side padding; successful Create does NOT mark paid.
8. Token request uses exact RSA signing, correct headers and cached expiration; service requests use exact minified-body SHA256/HMAC-SHA512, matching transmitted bytes and valid WIB timestamp; `X-EXTERNAL-ID` alphanumeric max16 collision-safe; no secrets in logs.
9. Inbound Inquiry/Payment endpoints authenticate bank requests using a **bank-proven** contract, enforce idempotency/replay protection and strict tenant/merchant/VA generation/slot correlation; do not accept payments on untrusted signatures or ambiguous IDs.
10. Payment Status sample `2002600` with `paymentFlagStatus="01"` and zero paidAmount remains **incomplete**, not paid; Report records reconcile by unique transaction evidence; duplicate/out-of-order callbacks never double-post.
11. Tenant organization phone is independent of admin contacts, and E.164 uniqueness remains invariant in both modes; phone change preserves historical VA and phone claims.
12. Test explicit empty `currentAccountNo` vs omission, and LTS nonempty Giro using actual merchant provisioning DEV/UAT before claiming real routing or settlement works.

**Current gate:** API request/response and signing documentation reviewed; mock HTTP foundation may proceed. A carefully scoped real BTN **DEV token-only** smoke test was subsequently requested by the user, subject to safe host verification. **Bank payment activation remains NO-GO** until Owner, merchant credential binding, inbound auth and bank DEV/UAT routing validation are complete.

## 20. API review ledger — official BTN v2.04 screenshots & PDF (16 Oct 2026)

**Purpose:** Preserve the exact information newly provided by the user for the pending Phase 04B.1+ implementation. **Do not infer missing data.** Sample values are illustrative and may not belong to a single request/response pair. Section B source page numbers refer to the printed *Page N of 52* in the BTN PDF. Headers/signature come from pp.7–12 and appendices D.2/D.3.

### 20.1 Nine API endpoints and concrete success/error samples

| # | Direction | Operation / path | Service as printed | Success responseCode | Negative example responseCode | JSON result shape |
|---|---|---|---|---|---|---|
| 1 | Liga Top Skor → BTN | `POST /snap/v1/access-token/b2b` | 73 | `2007300` | `4017300` (Unauthorized Signature) | `accessToken`, `tokenType`, `expiresIn`, `additionalInfo` |
| 2 | Liga Top Skor → BTN | `POST /snap/v1/transfer-va/create-va` | 27 | `2002700` | `4012701` (Access Token Invalid) | `virtualAccountData` object |
| 3 | Liga Top Skor → BTN | `POST /snap/v1/transfer-va/inquiry-va` | 30 | `2003000` | `4013001` (Access Token Invalid) | `virtualAccountData` object |
| 4 | Liga Top Skor → BTN | `POST /snap/v1/transfer-va/update-va` | 28 | `2002800` | `4012801` (Access Token Invalid) | `virtualAccountData` object |
| 5 | Liga Top Skor → BTN | `POST /snap/v1/transfer-va/delete-va` | 31 | `2003100` | `4013101` (Access Token Invalid) | `virtualAccountData` object |
| 6 | Liga Top Skor → BTN | `POST /snap/v1/transfer-va/report` | 35 | `2003500` | `4013501` (Access Token Invalid) | `virtualAccountData` **array** + `additionalInfo` |
| 7 | Liga Top Skor → BTN | `POST /snap/v1/transfer-va/status` | **25 printed / 26 implied by samples** | `2002600` | `4012601` (Access Token Invalid) | `virtualAccountData` object; **may represent incomplete payment** |
| 8 | BTN → Liga Top Skor | `POST /snap/v1/transfer-va/inquiry` | 24 | `2002400` | `4012401` (Access Token Invalid) | `virtualAccountData` **object in sample** (array in table) |
| 9 | BTN → Liga Top Skor | `POST /snap/v1/transfer-va/payment` | 25 | `2002500` | `4012501` (Access Token Invalid) | `virtualAccountData` object + `additionalInfo` |

**Direction is a hard interface boundary:** `/inquiry-va` is outbound VA lookup; `/inquiry` is a bank-initiated server callback. The two must not share controller behavior. Inbound URL's `https://{Your Domain}` is NOT `devapi.btn.co.id`.

### 20.2 Mandatory/conditional field checklists (requests)

| Operation | Fields (M = Mandatory; O = Optional; C = Conditional), lengths are declared string limits unless stated otherwise |
|---|---|
| Token | M `grantType="client_credentials"`; O `additionalInfo` object. Sample success `tokenType="Bearer"`, `expiresIn="900"` **string** (900 seconds). |
| Create VA | M `partnerServiceId` 8 (left-pad spaces), `customerNo` 14, `virtualAccountNo` 19, `virtualAccountName` 30, `trxId` 19, `totalAmount` object (`value` 21, `currency` 3), `virtualAccountTrxType` 1 (`"F"` in sample); O `expiredDate` 25, `additionalInfo` object (`description` 60, `payment` 40, `paymentCode` 11, `currentAccountNo` 16). |
| Inquiry VA | All M: `partnerServiceId` 8, `customerNo` 14, `virtualAccountNo` 19, `trxId` 19. |
| Update VA | Same M/O fields and lengths as Create VA; sample changes amount/name while retaining VA and `trxId`; **not** proof VA number can be changed. |
| Delete VA | All M: `partnerServiceId` 8, `customerNo` 14, `virtualAccountNo` 19, `trxId` 19. |
| Report VA | M `partnerServiceId` 8; O `startDate` 10 and `endDate` 10 (`yyyy-MM-dd`). |
| Status | M `partnerServiceId` 8, `customerNo` 15, `virtualAccountNo` 24, `inquiryRequestId` 12; O `paymentRequestId` 12 and `additionalInfo` object. |
| Inbound Inquiry | M `partnerServiceId` 8, `customerNo` 15, `virtualAccountNo` 24, `inquiryRequestId` 12; O `trxDateInit` 19, `channelCode` 4, `language` 2, `sourceBankCode` 3, `additionalInfo` (table incorrectly says `additionalIfo` String, JSON object). |
| Inbound Payment | M `partnerServiceId` 8, `customerNo` 15, `virtualAccountNo` 24, `paymentRequestId` 12; C `trxId` 19 (mandatory for VA started from Create VA); O `channelCode` 4, `hashedSourceAccountNo` 19, `sourceBankCode` 3, `paidAmount` / `totalAmount` objects (nested `value` 15 and `currency` 4 mandatory **when object present**), `trxDateTime` 10 in table, `referenceNo` 16, `journalNum` 6, `flagAdvise` 1 (default `"N"`), `billDetails` array, `freeTexts` array, `additionalInfo` object. |

### 20.3 Response data relevant for parsing and reconciliation

- **Create / Update:** `virtualAccountData` echoes merchant/payer/VA identity, amounts, type, expiry, and `additionalInfo`; request `virtualAccountName` max30 vs response max40. Create normal response text is `Request has been processed successfully`.
- **Inquiry VA:** response includes `totalAmount`, `paymentDate`, `expiredDate`, type, additionalInfo, and optional sample `paidBill="0"`; the sample alone cannot prove payment completion.
- **Report:** response `additionalInfo.{partnerServiceId,referenceNo,startDate,endDate}`; `virtualAccountData[]` may contain multiple rows for one VA, each with `trxDateTime`, `totalAmount` and `paidBills` (**payment nominal** in PDF definition). Sample amount is `"500000.00"`, `paidBills` `"10000"` and `"20000"`; treat rows as transactions, not a single VA record.
- **Status:** `virtualAccountData` includes `inquiryRequestId`, `paymentRequestId`, `paidAmount`, `totalAmount`, `transactionDate`, `referenceNo`, `paymentFlagStatus`, `paymentFlagReason.{english,indonesia}`, `billDetails[]`, `freeTexts[]`. Example `2002600` + `paidAmount="0.00"` + `paymentFlagStatus="01"` + `Transaction Incomplete` means **not yet paid**.
- **Inbound Inquiry:** sample response `responseCode="2002400"`, `inquiryStatus="00"`, `inquiryReason.Success`, VA identity, `inquiryRequestId`, totalAmount, billDetails, `virtualAccountTrxType="1"`, `feeAmount` and `additionalInfo`. Table and sample disagree on several fields/shapes; implement only after callback contract validation.
- **Inbound Payment:** sample response `responseCode="2002500"`, `paymentFlagStatus="00"`, `paymentFlagReason.Success`, VA identity, paid/total amounts, request/references, billDetails/freeTexts; sample contains broken JSON punctuation and length contradictions. The handler must authenticate, deduplicate and atomically correlate the correct bill and tenant before writing paid status.

### 20.4 Token and transaction authentication (pp.7–12, appendices)

**BTN key provisioning (p.7–8):** 2048-bit RSA private/public pair; partner hands **public key** to BTN for binding and receives **OAuth ID, API Key ID and API Key Secret** through protected exchange. OAuth ID is `X-CLIENT-KEY`; API Key ID is `X-PARTNER-ID`; API Key Secret is HMAC `clientSecret`. Never expose secrets in a document, screenshot, dump, log, or public crypto playground.

**Token (`POST /snap/v1/access-token/b2b`):** headers M `X-TIMESTAMP` (ISO8601 max25), `X-CLIENT-KEY` (OAuth ID), `X-SIGNATURE` (base64), `Origin` (registered domain). `stringToSign = X-CLIENT-KEY + "|" + X-TIMESTAMP`; sign as `SHA256withRSA(stringToSign, privateKey)`, encode signature Base64. Body `grantType="client_credentials"`, optional `additionalInfo:{}`; success `expiresIn="900"` (string; 15 min).

**Token-based API VA:** M `Content-Type: application/json`, `X-TIMESTAMP` (ISO8601 max25), `X-SIGNATURE` (Base64), `X-PARTNER-ID` (API Key ID), `X-EXTERNAL-ID` (unique per request, alphanumeric ≤16, no special chars), `CHANNEL-ID` (exactly 5 digits, preserve leading zero), `Origin` (domain). `Authorization: Bearer <accessToken>` is shown in examples but header table marks O; for token-based HMAC signing AccessToken is required as a signature input.

```text
bodyHash = lowercase(hex(SHA256(minify(RequestBody))))
stringToSign = HTTPMethod + ":" + EndpointUrl + ":" + AccessToken
             + ":" + bodyHash + ":" + X-TIMESTAMP
X-SIGNATURE = base64(HMAC-SHA512(stringToSign, clientSecret))
```

Use relative **path** as `EndpointUrl` (e.g. `/snap/v1/transfer-va/create-va`), preserve actual bytes of serialized compact JSON, field order and string value whitespace during signing/transmission. Form timestamp `YYYY-MM-DDTHH:mm:ss+07:00`, WIB real-time (PDF tolerance 120 seconds, wording to be clarified for strict ±). No milliseconds. Key-sensitive cryptographic tests must be local PHP/OpenSSL with dummy keys and fixtures, never paste secrets into the third-party websites pictured in the PDF.

**No-token RSA scenario:** A.1 diagram and D.2 include a service-without-token RSA scheme. The ordinary VA calls currently proposed use **token-based HMAC**. Any alternate no-token merchant configuration remains `[UNCONFIRMED]` until BTN confirms provisioning and full signing/verification contract.

### 20.5 Before first live DEV/UAT call — hard blockers

1. An active Platform account can access Switch Mode and the actual deployment mode is saved; the installed credential set has a recorded operator confirmation for the intended mode and its current credential fingerprint; BTN provider is intentionally enabled for the bank test environment. The confirmation does not prove BTN provisioning and no `BTN_CREDENTIAL_OWNER_*` environment metadata is required.
2. DEV merchant provisioning proves which account is the default and whether `currentAccountNo:""` vs omitted is accepted; LTS merchant separately tests dynamic receiving Giro per Tenant.
3. BINNA dedicated: multiple Tenants are allowed, but all funds use Giro Binna Banua, with complete `tenant_id` ledger correlation. LTS Student routes never default to Jubelse.
4. Bank-provided inbound Inquiry/Payment authenticity requirements, ACK/response time/retry/replay and correlator semantics established; no unverified public callback can confirm paid status.
5. Provider signing and token tests pass deterministically using fixtures; error handling supports timeout/unknown, 4xx, 409 and 5xx; no blind retry or secret logging.
6. Reconcile legacy DB schema vs repository migration mismatch and determine immutable payment/merchant/route snapshots before financial flow.
7. Confirm merchant-specific allowed 17-digit VA/phone suffix and padding, `trxId` lifecycle, VA replacement/delete/late-payment behavior, and expiry/full-vs-partial rules.

**Gates:** Phase 04B.1 may implement HTTP foundation and mock tests. Following the user's latest explicit request, a **separate, controlled real DEV Get Access Token B2B smoke test** within Phase 04B.1 is permitted *after mock signature tests pass and the target host is verified as BTN DEV*. It uses existing configured local environment values without displaying them. This does **not** authorize Create/Inquiry/Update/Delete/Report/Status VA, inbound payment settlement, or any production request. All financial provider actions remain NO-GO until their individual approval and readiness gates.

## 21. COMPLETE BANK PDF WIRE EXAMPLES — NINE APIS (source-faithful examples)

> **Koreksi kelengkapan v2.5:** Section 20 adalah *summary ledger*, sedangkan **Section 21** mencantumkan **request definition, contoh request, response definition, contoh sukses, contoh error** secara LENGKAP untuk SEMUA 9 API. Data bersumber dari PDF BTN v2.04 dan screenshot yang dikirim pengguna; contoh hanya ilustrasi BTN, bukan payload pelanggan nyata dan bukan jaminan API DEV mengembalikan data yang sama.

**Cara baca:** `M` Mandatory; `O` Optional; `C` Conditional. Panjang adalah angka yang **tertulis dalam PDF**, meskipun tidak cocok dengan contoh. Hierarki `a.b` atau `array[].field` merupakan path JSON hasil pengorganisasian tabel. Contoh disalin nilai/struktur field dari PDF, dengan pengubahan **hanya placeholder** pada `accessToken` dan **separate syntax-fix** pada Payment. Spasi padding di **dalam** nilai string dipertahankan dari ekstraksi PDF; sebelum pengiriman nyata harus dicocokkan dengan tabel panjang dan pengujian DEV. Batas tabel yang bertentangan dengan sampel **tidak** dipaksa menjadi valid secara diam-diam.

### 21.1. Get Access Token B2B — Service Code 73

- **Method:** `POST` · **Path:** `/snap/v1/access-token/b2b` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 13–14 (*Page N of 52*).
- **Contoh responseCode normal:** `2007300` · **contoh responseCode negatif:** `4017300`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| grantType | M | string | — | Only `client_credentials` per PDF. |
| additionalInfo | O | JSON object | — | Contoh `{}`. |

#### Sample Body Request — contoh BTN

```json
{
  "grantType": "client_credentials",
  "additionalInfo": {}
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | Contoh `2007300`/`4017300`. |
| responseMessage | string | 60 | Contoh `Successful` / `Unauthorized Signature`. |
| accessToken | string | — | Bearer token; hanya respons sukses; jangan log. |
| tokenType | string | — | Contoh `Bearer`. |
| expiresIn | string | — | Contoh `"900"` STRING, satuan detik. |
| additionalInfo | JSON object | — | Contoh `{}`. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2007300",
  "responseMessage": "Successful",
  "accessToken": "[REDACTED_PDF_EXAMPLE_TOKEN]",
  "tokenType": "Bearer",
  "expiresIn": "900",
  "additionalInfo": {}
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4017300",
  "responseMessage": "Unauthorized Signature"
}
```

#### Catatan integrasi dan kontradiksi

Field `accessToken` dalam contoh PDF adalah contoh dan **diganti placeholder redaksi** di sini; seluruh field dan bentuk JSON dipertahankan. Nilai `expiresIn` wajib diparse sebagai angka detik dari string. Contoh gagal adalah kegagalan signature, bukan permasalahan Giro.

### 21.2. Create VA — Service Code 27

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/create-va` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 15–17 (*Page N of 52*).
- **Contoh responseCode normal:** `2002700` · **contoh responseCode negatif:** `4012701`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank + institusi; left-pad spasi; contoh PDF padding berbeda dari panjang tabel. |
| customerNo | M | string | 14 | Nomor pelanggan. |
| virtualAccountNo | M | string | 19 | Nomor Virtual Account. |
| virtualAccountName | M | string | 30 | Nama Virtual Account. |
| trxId | M | string | 19 | ID transaksi unik. |
| totalAmount | M | object | — | Objek jumlah tagihan. |
| totalAmount.value | M | string | 21 | Nominal dalam format string desimal. |
| totalAmount.currency | M | string | 3 | Contoh `IDR`. |
| virtualAccountTrxType | M | string | 1 | Jenis Full/Partial; sample `F`. |
| expiredDate | O | string | 25 | Tanggal kedaluwarsa; contoh string kosong. |
| additionalInfo | O | object | — | Informasi tambahan. |
| additionalInfo.description | O | string | 60 | Deskripsi. |
| additionalInfo.payment | O | string | 40 | Jenis pembayaran. |
| additionalInfo.paymentCode | O | string | 11 | Kode pembayaran. |
| additionalInfo.currentAccountNo | O | string | 16 | Nomor Giro tujuan; default merchant disampaikan senior BTN untuk nilai kosong. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "    93333",
  "customerNo": "123456789012",
  "virtualAccountNo": "    93333123456789012",
  "virtualAccountName": "Kevin Kamaluddin",
  "trxId": "BTN0012345",
  "totalAmount": {
    "value": "200000.00",
    "currency": "IDR"
  },
  "virtualAccountTrxType": "F",
  "expiredDate": "",
  "additionalInfo": {
    "description": "12345679237",
    "payment": "FEE PETOJO",
    "paymentCode": "330088",
    "currentAccountNo": ""
  }
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2002700` normal, `4012701` negatif. |
| responseMessage | string | 60 | Pesan provider. |
| virtualAccountData | object | — | Objek VA. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 14 | Nomor pelanggan. |
| virtualAccountData.virtualAccountNo | string | 19 | VA. |
| virtualAccountData.virtualAccountName | string | 40 | Response 40, request 30. |
| virtualAccountData.trxId | string | 19 | ID transaksi. |
| virtualAccountData.totalAmount | object | — | Jumlah tagihan. |
| virtualAccountData.totalAmount.value | string | 21 | Nominal. |
| virtualAccountData.totalAmount.currency | string | 3 | Mata uang. |
| virtualAccountData.virtualAccountTrxType | string | 1 | Jenis transaksi. |
| virtualAccountData.expiredDate | string | 25 | Expiry. |
| virtualAccountData.additionalInfo | object | — | Informasi tambahan. |
| virtualAccountData.additionalInfo.description | string | 60 | Deskripsi. |
| virtualAccountData.additionalInfo.payment | string | 40 | Jenis pembayaran. |
| virtualAccountData.additionalInfo.paymentCode | string | 11 | Kode pembayaran. |
| virtualAccountData.additionalInfo.currentAccountNo | string | 16 | Giro tujuan. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2002700",
  "responseMessage": "Request has been processed successfully",
  "virtualAccountData": {
    "partnerServiceId": "    93333",
    "customerNo": "123456789012",
    "virtualAccountNo": "    93333123456789012",
    "virtualAccountName": "Kevin Kamaluddin",
    "trxId": "BTN0012345",
    "totalAmount": {
      "value": "200000.00",
      "currency": "IDR"
    },
    "virtualAccountTrxType": "F",
    "expiredDate": "",
    "additionalInfo": {
      "description": "12345679237",
      "payment": "FEE PETOJO",
      "paymentCode": "330088",
      "currentAccountNo": ""
    }
  }
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4012701",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Contoh PDF memakai ruang padding di dalam string (jangan `trim()` sebelum signature). Spasi dalam contoh sumber dapat bertentangan dengan batas 8/19; pengirim nyata harus mengikuti hasil pengujian BTN DEV. Contoh `F` tidak membuktikan Partial. **Create VA sukses ≠ tagihan lunas.**

### 21.3. Inquiry VA — Service Code 30

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/inquiry-va` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 18–19 (*Page N of 52*).
- **Contoh responseCode normal:** `2003000` · **contoh responseCode negatif:** `4013001`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank/institusi left-pad spasi. |
| customerNo | M | string | 14 | Nomor pelanggan. |
| virtualAccountNo | M | string | 19 | Nomor VA. |
| trxId | M | string | 19 | ID transaksi unik menurut tabel. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "   93333",
  "customerNo": "123456789012",
  "virtualAccountNo": "   93333123456789012",
  "trxId": "BTN0012345"
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2003000`/`4013001`. |
| responseMessage | string | 60 | Pesan provider. |
| virtualAccountData | object | — | Data VA. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 14 | Customer. |
| virtualAccountData.virtualAccountNo | string | 19 | VA. |
| virtualAccountData.virtualAccountName | string | 40 | Nama VA. |
| virtualAccountData.trxId | string | 19 | ID transaksi. |
| virtualAccountData.totalAmount | object | — | Total tagihan. |
| virtualAccountData.totalAmount.value | string | 21 | Jumlah. |
| virtualAccountData.totalAmount.currency | string | 3 | Mata uang. |
| virtualAccountData.paidBill | string | Tidak tercantum | Hanya terdapat dalam contoh response, artinya belum dipastikan. |
| virtualAccountData.virtualAccountTrxType | string | 1 | Jenis. |
| virtualAccountData.expiredDate | string | 25 | Expiry. |
| virtualAccountData.paymentDate | string | 25 | Tanggal bayar. |
| virtualAccountData.additionalInfo | object | — | Deskripsi dll. |
| virtualAccountData.additionalInfo.description | string | 60 | Deskripsi. |
| virtualAccountData.additionalInfo.payment | string | 40 | Jenis pembayaran. |
| virtualAccountData.additionalInfo.paymentCode | string | 11 | Kode jenis pembayaran. |
| virtualAccountData.additionalInfo.currentAccountNo | string | 16 | Giro tujuan. |
| virtualAccountData.currency (duplikat tabel) | string | 3 | Tabel mengulang currency; bukan field kedua yang harus dibuat. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2003000",
  "responseMessage": "Request has been processed successfully",
  "virtualAccountData": {
    "partnerServiceId": "     93333",
    "customerNo": "123456789012",
    "virtualAccountNo": "    93333123456789012",
    "virtualAccountName": "Kevin Kamaluddin Updated",
    "trxId": "BTN0012345",
    "totalAmount": {
      "value": "99000.00",
      "currency": "IDR"
    },
    "paidBill": "0",
    "virtualAccountTrxType": "F",
    "expiredDate": "",
    "paymentDate": "",
    "additionalInfo": {
      "description": "12345679237",
      "payment": "FEE PETOJO",
      "paymentCode": "330088",
      "currentAccountNo": ""
    }
  }
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4013001",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

`paidBill: "0"` muncul di contoh sukses tapi **tidak** pada tabel response. Jangan ubah `paidBill` ke boolean dan jangan mengambil kesimpulan lunas dari field itu tanpa kontrak BTN. `currency` diduplikasi pada tabel; contoh JSON hanya sekali.

### 21.4. Update VA — Service Code 28

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/update-va` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 20–22 (*Page N of 52*).
- **Contoh responseCode normal:** `2002800` · **contoh responseCode negatif:** `4012801`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank/institusi left-pad spasi. |
| customerNo | M | string | 14 | Nomor pelanggan. |
| virtualAccountNo | M | string | 19 | VA yang dituju untuk perubahan. |
| virtualAccountName | M | string | 30 | Nama VA. |
| trxId | M | string | 19 | ID transaksi unik menurut tabel; contoh memakai ID Create sebelumnya. |
| totalAmount | M | object | — | Objek nominal. |
| totalAmount.value | M | string | 21 | Nominal tagihan. |
| totalAmount.currency | M | string | 3 | `IDR` pada contoh. |
| virtualAccountTrxType | M | string | 1 | `F` pada contoh. |
| expiredDate | O | string | 25 | Tanggal kedaluwarsa. |
| additionalInfo | O | object | — | Informasi tambahan. |
| additionalInfo.description | O | string | 60 | Deskripsi. |
| additionalInfo.payment | O | string | 40 | Jenis pembayaran. |
| additionalInfo.paymentCode | O | string | 11 | Kode jenis pembayaran. |
| additionalInfo.currentAccountNo | O | string | 16 | Nomor Giro tujuan. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "    93333",
  "customerNo": "123456789012",
  "virtualAccountNo": "    93333123456789012",
  "virtualAccountName": "Kevin Kamaluddin Updated",
  "trxId": "BTN0012345",
  "totalAmount": {
    "value": "99000.00",
    "currency": "IDR"
  },
  "virtualAccountTrxType": "F",
  "expiredDate": "",
  "additionalInfo": {
    "description": "12345679237",
    "payment": "FEE PETOJO",
    "paymentCode": "330088",
    "currentAccountNo": ""
  }
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2002800`/`4012801`. |
| responseMessage | string | 60 | Pesan provider. |
| virtualAccountData | object | — | Objek VA. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 14 | Nomor pelanggan. |
| virtualAccountData.virtualAccountNo | string | 19 | VA. |
| virtualAccountData.virtualAccountName | string | 40 | Response 40 vs request 30. |
| virtualAccountData.trxId | string | 19 | ID transaksi. |
| virtualAccountData.totalAmount | object | — | Nominal. |
| virtualAccountData.totalAmount.value | string | 21 | Jumlah. |
| virtualAccountData.totalAmount.currency | string | 3 | Mata uang. |
| virtualAccountData.virtualAccountTrxType | string | 1 | Jenis transaksi. |
| virtualAccountData.expiredDate | string | 25 | Expiry. |
| virtualAccountData.additionalInfo | object | — | Informasi tambahan. |
| virtualAccountData.additionalInfo.description | string | 60 | Deskripsi. |
| virtualAccountData.additionalInfo.payment | string | 40 | Jenis pembayaran. |
| virtualAccountData.additionalInfo.paymentCode | string | 11 | Kode jenis pembayaran. |
| virtualAccountData.additionalInfo.currentAccountNo | string | 16 | Giro tujuan. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2002800",
  "responseMessage": "Request has been processed successfully",
  "virtualAccountData": {
    "partnerServiceId": "    93333",
    "customerNo": "123456789012",
    "virtualAccountNo": "    93333123456789012",
    "virtualAccountName": "Kevin Kamaluddin Updated",
    "trxId": "BTN0012345",
    "totalAmount": {
      "value": "99000.00",
      "currency": "IDR"
    },
    "virtualAccountTrxType": "F",
    "expiredDate": "",
    "additionalInfo": {
      "description": "12345679237",
      "payment": "FEE PETOJO",
      "paymentCode": "330088",
      "currentAccountNo": ""
    }
  }
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4012801",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Contoh update memakai `trxId` yang sama dengan Create sambil mengubah `virtualAccountName` dan nominal; tidak membuktikan wajib reuse trxId atau bahwa nomor VA/Giro dapat dipindahkan. Jangan mengubah VA yang punya pembayaran in-flight.

### 21.5. Delete VA — Service Code 31

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/delete-va` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 23–24 (*Page N of 52*).
- **Contoh responseCode normal:** `2003100` · **contoh responseCode negatif:** `4013101`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank+institusi; tabel left-pad spasi, contoh request tidak padded. |
| customerNo | M | string | 14 | Nomor pelanggan. |
| virtualAccountNo | M | string | 19 | Nomor VA. |
| trxId | M | string | 19 | ID transaksi unik. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "93333",
  "customerNo": "123456789012",
  "virtualAccountNo": "93333123456789012",
  "trxId": "BTN0012345"
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2003100`/`4013101`. |
| responseMessage | string | 60 | Pesan provider. |
| virtualAccountData | object | — | Data VA terhapus. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 14 | Nomor pelanggan. |
| virtualAccountData.virtualAccountNo | string | 19 | Nomor VA. |
| virtualAccountData.trxId | string | 19 | ID transaksi. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2003100",
  "responseMessage": "Request has been processed successfully",
  "virtualAccountData": {
    "partnerServiceId": "    93333",
    "customerNo": "123456789012",
    "virtualAccountNo": "    93333123456789012",
    "trxId": "BTN0012345"
  }
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4013101",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Contoh Delete request **tanpa left padding**, tetapi response memakai padding. Tabel mengklaim contoh formula kode response `200 + 36 + 00` walau service 31 dan contoh sukses `2003100`. Delete tidak otomatis membatalkan dana yang sudah masuk.

### 21.6. Report VA — Service Code 35

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/report` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 25–27 (*Page N of 52*).
- **Contoh responseCode normal:** `2003500` · **contoh responseCode negatif:** `4013501`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank/institusi left-pad spasi. |
| startDate | O | string | 10 | Tanggal awal `yyyy-MM-dd`. |
| endDate | O | string | 10 | Tanggal akhir `yyyy-MM-dd`, sample string kosong. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "93333",
  "startDate": "2016-10-03",
  "endDate": ""
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2003500`/`4013501`. |
| responseMessage | string | 60 | Pesan provider. |
| additionalInfo | object | — | Metadata report. |
| additionalInfo.partnerServiceId | string | 5 | Response 5, request 8. |
| additionalInfo.referenceNo | string | 20 | Nomor referensi report. |
| additionalInfo.startDate | string | 10 | Tanggal awal. |
| additionalInfo.endDate | string | 10 | Tanggal akhir. |
| virtualAccountData | array of objects | — | Beberapa transaksi pembayaran; bukan satu VA saja. |
| virtualAccountData[].partnerServiceId | string | 5 | Response 5. |
| virtualAccountData[].virtualAccountNo | string | 19 | Nomor VA. |
| virtualAccountData[].virtualAccountName | string | 40 | Nama VA. |
| virtualAccountData[].customerNo | string | 14 | Nomor pelanggan. |
| virtualAccountData[].trxDateTime | string | 25 | Tanggal transaksi. |
| virtualAccountData[].totalAmount | object | — | Nominal tagihan. |
| virtualAccountData[].totalAmount.value | string | 16,2 | Presisi tertera `16,2`, bukan panjang JSON pasti. |
| virtualAccountData[].totalAmount.currency | string | 3 | Tabel `Currency`, sample `currency`. |
| virtualAccountData[].paidBills | string | 16 | Nominal pembayaran, BUKAN otomatis jumlah tagihan. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2003500",
  "responseMessage": "Request has been processed successfully",
  "additionalInfo": {
    "partnerServiceId": "91357",
    "referenceNo": "BTN561867632",
    "startDate": "2018-02-01",
    "endDate": "2018-02-20"
  },
  "virtualAccountData": [
    {
      "partnerServiceId": "91357",
      "customerNo": "00108560660600",
      "virtualAccountName": "IBB PARSIAL",
      "virtualAccountNo": "9135700108560660600",
      "trxDateTime": "20180206T170135Z",
      "totalAmount": {
        "value": "500000.00",
        "currency": "IDR"
      },
      "paidBills": "10000"
    },
    {
      "partnerServiceId": "91357",
      "customerNo": "00108560660600",
      "virtualAccountName": "IBB PARSIAL",
      "virtualAccountNo": "9135700108560660600",
      "trxDateTime": "20180213T110002Z",
      "totalAmount": {
        "value": "500000.00",
        "currency": "IDR"
      },
      "paidBills": "20000"
    }
  ]
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4013501",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Request contoh tahun **2016**, respons contoh tahun **2018** dengan `partnerServiceId` berbeda: jangan diperlakukan pasangan query hasil nyata. `virtualAccountData` array, `paidBills` nominal pembayaran, bukan jumlah tagihan. Service code tabel 35 tetapi formula ilustrasi 14.

### 21.7. Status Pembayaran VA — Service Code 25 (tabel; 26 pada sampel kode)

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/status` · **Arah:** **Liga Top Skor → BTN** · **BTN PDF v2.04:** p. 34–37 (*Page N of 52*).
- **Contoh responseCode normal:** `2002600` · **contoh responseCode negatif:** `4012601`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank/institusi. |
| customerNo | M | string | 15 | Panjang request 15, response 14. |
| virtualAccountNo | M | string | 24 | Panjang request 24, response 22. |
| inquiryRequestId | M | string | 12 | Contoh request melampaui batas 12. |
| paymentRequestId | O | string | 12 | Contoh request melampaui batas 12. |
| additionalInfo | O | object | — | Contoh `{}`. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "    9000",
  "customerNo": "085933245068",
  "virtualAccountNo": "    9000085933245068",
  "inquiryRequestId": "05221501099104",
  "paymentRequestId": "05221501099104",
  "additionalInfo": {}
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | Sample `2002600`/`4012601`, meski service code tertulis 25. |
| responseMessage | string | 60 | `Success` pada sample. |
| virtualAccountData | object | — | Data status pembayaran. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 14 | Request 15. |
| virtualAccountData.virtualAccountNo | string | 22 | Request 24. |
| virtualAccountData.inquiryRequestId | string | 12 | ID inquiry. |
| virtualAccountData.paymentRequestId | string | 12 | Sample lebih panjang. |
| virtualAccountData.paidAmount | object | — | Nominal terbayar. |
| virtualAccountData.paidAmount.value | string | 15 | Jumlah bayar. |
| virtualAccountData.paidAmount.currency | string | 4 | Mata uang. |
| virtualAccountData.totalAmount | object | — | Jumlah total. |
| virtualAccountData.totalAmount.value | string | 15 | Nilai total. |
| virtualAccountData.totalAmount.currency | string | 4 | Mata uang. |
| virtualAccountData.transactionDate | string | 25 | Timestamp transaksi. |
| virtualAccountData.referenceNo | string | 16 | Referensi. |
| virtualAccountData.paymentFlagStatus | string | 2 | Status flag pembayaran. |
| virtualAccountData.paymentFlagReason | object | — | Alasan status. |
| virtualAccountData.paymentFlagReason.english | string | 50 | Pesan EN. |
| virtualAccountData.paymentFlagReason.indonesia | string | 50 | Pesan ID. |
| virtualAccountData.billDetails | array of objects | — | Detail tagihan. |
| virtualAccountData.billDetails[].billCode | string | 7 | Kode tagihan. |
| virtualAccountData.billDetails[].billNo | string | 60 | Nomor tagihan. |
| virtualAccountData.billDetails[].billName | string | 40 | Nama tagihan. |
| virtualAccountData.billDetails[].billShortName | string | 20 | Nama pendek. |
| virtualAccountData.billDetails[].billDescription | object | — | Deskripsi. |
| virtualAccountData.billDetails[].billDescription.english | string | 50 | EN. |
| virtualAccountData.billDetails[].billDescription.indonesia | string | 50 | ID. |
| virtualAccountData.billDetails[].billSubCompany | string | 5 | Subcompany. |
| virtualAccountData.billDetails[].billAmount | object | — | Tagihan. |
| virtualAccountData.billDetails[].billAmount.value | string | 15 | Nominal. |
| virtualAccountData.billDetails[].billAmount.currency | string | 4 | Currency. |
| virtualAccountData.billDetails[].additionalInfo | object | — | Info tambahan. |
| virtualAccountData.freeTexts | array of objects | — | Teks bebas. |
| additionalInfo | object | — | Info tambahan top-level pada sampel. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2002600",
  "responseMessage": "Success",
  "virtualAccountData": {
    "partnerServiceId": "99017",
    "customerNo": "00000276020",
    "virtualAccountNo": "9901700000276020",
    "inquiryRequestId": "12355",
    "paymentRequestId": "abcdef123456abcde",
    "paidAmount": {
      "value": "0.00",
      "currency": "IDR"
    },
    "totalAmount": {
      "value": "67265000.00",
      "currency": "IDR"
    },
    "transactionDate": "2024-06-09T20:32:29+07:00",
    "referenceNo": "REF01234567",
    "paymentFlagStatus": "01",
    "paymentFlagReason": {
      "english": "Transaction Incomplete",
      "indonesia": "Transaksi Belum Selesai"
    },
    "billDetails": [
      {
        "billCode": "01",
        "billNo": "00000276020",
        "billName": "0000725117 - PT. ADARO INDONESIA",
        "billShortName": "PT. ADARO INDONESIA",
        "billDescription": {
          "indonesia": "0000725117 - PT. ADARO INDONESIA",
          "english": "0000725117 - PT. ADARO INDONESIA"
        },
        "billSubCompany": "00000",
        "billAmount": {
          "value": "67265000.00",
          "currency": "IDR"
        },
        "additionalInfo": {}
      }
    ],
    "freeTexts": []
  },
  "additionalInfo": {}
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4012601",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Header service code tertulis **25**, respons contoh memakai service **26** (`2002600`,`4012601`). Request `customerNo` 15 vs response 14; request `virtualAccountNo` 24 vs response 22; `paymentRequestId` contoh lebih panjang dari 12. Sukses API **tidak** berarti lunas: contoh status `01`/`Transaction Incomplete` dengan `paidAmount=0.00`.

### 21.8. Transfer VA Inquiry (inbound) — Service Code 24

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/inquiry` · **Arah:** **BTN → Liga Top Skor** · **BTN PDF v2.04:** p. 28–30 (*Page N of 52*).
- **Contoh responseCode normal:** `2002400` · **contoh responseCode negatif:** `4012401`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank/institusi left-pad spasi. |
| customerNo | M | string | 15 | Nomor pelanggan; beda Create 14. |
| virtualAccountNo | M | string | 24 | Nomor VA; beda Create 19. |
| trxDateInit | O | string | 19 | Tabel: ID transaksi unik; contoh timestamp panjang 25 (kontradiksi). |
| channelCode | O | string | 4 | Contoh JSON NUMBER `6011`, meski tabel String. |
| language | O | string | 2 | Contoh `ID`. |
| sourceBankCode | O | string | 3 | Contoh `200`. |
| inquiryRequestId | M | string | 12 | ID permintaan inquiry. |
| additionalIfo / additionalInfo | O | string dalam tabel, object dalam contoh | — | Tabel mengeja `additionalIfo` dan type String, contoh menggunakan `additionalInfo:{}`. |

#### Sample Body Request — contoh BTN

```json
{
  "partnerServiceId": "    9000",
  "customerNo": "085933245068",
  "virtualAccountNo": "    9000085933245068",
  "trxDateInit": "2020-12-31T23:59:59+07:00",
  "channelCode": 6011,
  "language": "ID",
  "sourceBankCode": "200",
  "inquiryRequestId": "abcdef-12345",
  "additionalInfo": {}
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2002400`/`4012401`. |
| responseMessage | string | 60 | Pesan provider/Liga Top Skor. |
| virtualAccountData | Array menurut tabel / object menurut sample | — | Pertentangan dokumentasi; sample OBJECT. |
| virtualAccountData.inquiryStatus | string | 2 / 4 | Muncul dua kali dengan ukuran berbeda. |
| virtualAccountData.inquiryReason | object | — | Pesan inquiry. |
| virtualAccountData.inquiryReason.english | string | 50 | EN. |
| virtualAccountData.inquiryReason.indonesia | string | 50 | ID. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 15 | Nomor pelanggan. |
| virtualAccountData.virtualAccountNo | string | 24 | Nomor VA. |
| virtualAccountData.virtualAccountName | string | 40 | Nama VA. |
| virtualAccountData.inquiryRequestId | string | 12 | ID inquiry. |
| virtualAccountData.totalAmount | object | Contoh saja | Sampel punya objek totalAmount; tabel tidak jelas. |
| virtualAccountData.totalAmount.value | string | Contoh saja | Nominal. |
| virtualAccountData.totalAmount.currency | string | Contoh saja | `IDR`. |
| virtualAccountData.subCompany | string | 6 | Kode subcompany. |
| virtualAccountData.billDetails | array of objects | 25? di tabel | Rincian tagihan. |
| virtualAccountData.billDetails[].billCode | string | 1 | Sampel `01` dua karakter. |
| virtualAccountData.billDetails[].billNo | string | Contoh saja | Tidak tercantum di tabel. |
| virtualAccountData.billDetails[].billName | string | 21 | Nama tagihan. |
| virtualAccountData.billDetails[].billDescription | object | Contoh saja | Tidak tertera eksplisit. |
| virtualAccountData.billDetails[].billDescription.english | string | Contoh saja | EN. |
| virtualAccountData.billDetails[].billDescription.indonesia | string | Contoh saja | ID. |
| virtualAccountData.billDetails[].billSubAmount | string | Contoh saja | Tidak tertera eksplisit. |
| virtualAccountData.billDetails[].billSubCompany | string | 6 | Tercantum di tabel, tidak muncul sampel. |
| virtualAccountData.billDetails[].billAmount | object | — | Jumlah tagihan. |
| virtualAccountData.billDetails[].billAmount.value | string | 16,2 | Nilai. |
| virtualAccountData.billDetails[].billAmount.currency | string | 3 | Currency. |
| virtualAccountData.virtualAccountTrxType | string | Contoh saja | `"1"`; Create/Update sample `"F"`. |
| virtualAccountData.feeAmount | object | Contoh saja | Biaya, artinya belum dinyatakan. |
| virtualAccountData.feeAmount.value | string | Contoh saja | Nilai contoh. |
| virtualAccountData.feeAmount.currency | string | Contoh saja | Mata uang. |
| virtualAccountData.additionalInfo | object | — | Contoh `{}`. |

#### Sample Body Response Normal — contoh BTN

```json
{
  "responseCode": "2002400",
  "responseMessage": "Successful",
  "virtualAccountData": {
    "inquiryStatus": "00",
    "inquiryReason": {
      "english": "Success",
      "indonesia": "Sukses"
    },
    "partnerServiceId": "    9000",
    "customerNo": "085933245068",
    "virtualAccountNo": "      9000085933245068",
    "virtualAccountName": "Danny Andrianto",
    "inquiryRequestId": "abcdef-12345",
    "totalAmount": {
      "value": "12345678.00",
      "currency": "IDR"
    },
    "subCompany": "00000",
    "billDetails": [
      {
        "billCode": "01",
        "billNo": "01",
        "billName": "Danny Andrianto",
        "billDescription": {
          "english": "12345678.00",
          "indonesia": "IDR"
        },
        "billSubAmount": "00000",
        "billAmount": {
          "value": "12345678.00",
          "currency": "IDR"
        }
      }
    ],
    "virtualAccountTrxType": "1",
    "feeAmount": {
      "value": "12345678.00",
      "currency": "IDR"
    },
    "additionalInfo": {}
  }
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4012401",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Tabel request `additionalIfo` String, sampel `additionalInfo` object; `trxDateInit` sample tanggal lebih panjang dari 19; `channelCode` tabel String tapi contoh NUMBER. Response `virtualAccountData` tabel array tetapi contoh object, `inquiryStatus` muncul dua kali dengan batas berbeda. Jangan memaksakan decoder tanpa keputusan kontrak bank. Ini **callback dari bank ke server**, bukan Laravel call keluar.

### 21.9. Transfer VA Payment (inbound) — Service Code 25

- **Method:** `POST` · **Path:** `/snap/v1/transfer-va/payment` · **Arah:** **BTN → Liga Top Skor** · **BTN PDF v2.04:** p. 30–33 (*Page N of 52*).
- **Contoh responseCode normal:** `2002500` · **contoh responseCode negatif:** `4012501`.

#### Request Definition (tabel field lengkap)

| JSON path | M/O/C | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|---|
| partnerServiceId | M | string | 8 | Kode bank/institusi left-pad spasi. |
| customerNo | M | string | 15 | Nomor pelanggan. |
| virtualAccountNo | M | string | 24 | Nomor VA. |
| trxId | C | string | 19 | Wajib bila VA dimulai dari Create VA; contoh ID sama dengan referenceNo tetapi tidak dianggap aturan universal. |
| paymentRequestId | M | string | 12 | Dideskripsikan sama dengan inquiryRequestId inbound Inquiry; sample 14 digit. |
| channelCode | O | string | 4 | Sample NUMBER `6017`, tabel String. |
| hashedSourceAccountNo | O | string | 19 | Nomor akun sumber tersamarkan/hashed. |
| sourceBankCode | O | string | 3 | Kode bank sumber. |
| paidAmount | O | object | — | Objek nominal pembayaran. |
| paidAmount.value | M jika objek ada | string | 15 | Nilai pembayaran. |
| paidAmount.currency | M jika objek ada | string | 4 | Mata uang. |
| totalAmount | O | object | — | Objek total tagihan. |
| totalAmount.value | M jika objek ada | string | 15 | Total nilai. |
| totalAmount.currency | M jika objek ada | string | 4 | Mata uang. |
| trxDateTime | O | string | 10 | Tabel max10 tetapi sample ISO datetime >10. |
| referenceNo | O | string | 16 | Sample lebih panjang. |
| journalNum | O | string | 6 | Sample 7 karakter. |
| flagAdvise | O | string | 1 | Default `N`. |
| billDetails | O | array of objects | — | Informasi tagihan. |
| billDetails[].billName | O | string | 20 | Nama tagihan. |
| freeTexts | O | array of objects | — | Teks bebas. |
| additionalInfo | O | object | — | Informasi tambahan. |

#### Sample Body Request — contoh BTN

**Bentuk sumber PDF (punya trailing comma; bukan JSON valid):**

```text
{
"partnerServiceId": "     9000",
"customerNo": "085933245068",
"virtualAccountNo": "     9000085933245068",
"trxId": "2023052200100000026",
"paymentRequestId": "05221501099104",
"channelCode": 6017,
"hashedSourceAccountNo": "*************617679",
"sourceBankCode": "200",
"paidAmount": {
"value": "60000.00",
"currency": "IDR"
},
"totalAmount": {
"value": "60000.00",
"currency": "IDR"
},
"trxDateTime": "2022-11-21T11:22:18Z",
"referenceNo": "2023052200100000026",
"journalNum": "6200423",
"flagAdvise": "N",
"billDetails": [{
"billName": "GP-088809283580",
}],
"freeTexts": [],
"additionalInfo": {}
}
```

**Fixture JSON yang dapat diparse — koreksi tanda baca saja, bukan koreksi field/length:**

```json
{
  "partnerServiceId": "     9000",
  "customerNo": "085933245068",
  "virtualAccountNo": "     9000085933245068",
  "trxId": "2023052200100000026",
  "paymentRequestId": "05221501099104",
  "channelCode": 6017,
  "hashedSourceAccountNo": "*************617679",
  "sourceBankCode": "200",
  "paidAmount": {
    "value": "60000.00",
    "currency": "IDR"
  },
  "totalAmount": {
    "value": "60000.00",
    "currency": "IDR"
  },
  "trxDateTime": "2022-11-21T11:22:18Z",
  "referenceNo": "2023052200100000026",
  "journalNum": "6200423",
  "flagAdvise": "N",
  "billDetails": [
    {
      "billName": "GP-088809283580"
    }
  ],
  "freeTexts": [],
  "additionalInfo": {}
}
```

#### Response Definition (tabel field lengkap)

| JSON path | Tipe menurut PDF | Panjang menurut PDF | Keterangan |
|---|---|---|---|
| responseCode | string | 7 | `2002500`/`4012501`. |
| responseMessage | string | 60 | Pesan provider/Liga Top Skor. |
| virtualAccountData | object | — | Rincian pembayaran. |
| virtualAccountData.paymentFlagStatus | string | 2 | Contoh `00`. |
| virtualAccountData.paymentFlagReason | object | — | Alasan status. |
| virtualAccountData.paymentFlagReason.english | string | 50 | EN. |
| virtualAccountData.paymentFlagReason.indonesia | string | 50 | ID. |
| virtualAccountData.partnerServiceId | string | 8 | Kode merchant. |
| virtualAccountData.customerNo | string | 15 | Customer. |
| virtualAccountData.virtualAccountNo | string | 24 | VA. |
| virtualAccountData.virtualAccountName | string | 40 | Nama VA. |
| virtualAccountData.trxId | string | Contoh saja | Contoh ada, response table tidak eksplisit. |
| virtualAccountData.paymentRequestId | string | 12 | ID request payment; sample 14. |
| virtualAccountData.paidAmount | object | — | Nominal bayar. |
| virtualAccountData.paidAmount.value | string | 15 | Nilai. |
| virtualAccountData.paidAmount.currency | string | 4 | Mata uang. |
| virtualAccountData.totalAmount | object | — | Total. |
| virtualAccountData.totalAmount.value | string | 15 | Nilai. |
| virtualAccountData.totalAmount.currency | string | 4 | Mata uang. |
| virtualAccountData.trxDateTime | string | 10 | Sample ISO timestamp panjang. |
| virtualAccountData.referenceNo | string | 16 | Sample panjang. |
| virtualAccountData.journalNum | string | 6 | Sample 7. |
| virtualAccountData.flagAdvise | string | 1 | Default `N`. |
| virtualAccountData.billDetails | array of objects | — | Rincian. |
| virtualAccountData.billDetails[].billName | string | 20 | Nama tagihan. |
| virtualAccountData.freeTexts | array of objects | — | Teks bebas. |
| additionalInfo | object | — | Info tambahan top-level. |

#### Sample Body Response Normal — contoh BTN

**Bentuk sumber PDF (koma hilang setelah `virtualAccountNo`, trailing comma pada billDetails; bukan JSON valid):**

```text
{
"responseCode": "2002500",
"responseMessage": "Successful",
"virtualAccountData": {
"paymentFlagStatus":"00",
"paymentFlagReason": {
"english":"Success",
"indonesia":"Sukses"
},
"partnerServiceId": "     9000",
"customerNo": "085933245068",
"virtualAccountNo": "     9000085933245068"
"virtualAccountName": "GP-088809283580",
"trxId": "2023052200100000026",
"paymentRequestId": "05221501099104",
"paidAmount": {
"value": "60000.00",
"currency": "IDR"
},
"totalAmount": {
"value": "60000.00",
"currency": "IDR"
},
"trxDateTime": "2022-11-21T11:22:18Z",
"referenceNo": "2023052200100000026",
"journalNum": "6200423",
"flagAdvise": "N",
"billDetails": [{
"billName": "GP-088809283580",
}],
"freeTexts": []
},
"additionalInfo": {}
}
```

**Fixture JSON yang dapat diparse — hanya sintaks diperbaiki:**

```json
{
  "responseCode": "2002500",
  "responseMessage": "Successful",
  "virtualAccountData": {
    "paymentFlagStatus": "00",
    "paymentFlagReason": {
      "english": "Success",
      "indonesia": "Sukses"
    },
    "partnerServiceId": "     9000",
    "customerNo": "085933245068",
    "virtualAccountNo": "     9000085933245068",
    "virtualAccountName": "GP-088809283580",
    "trxId": "2023052200100000026",
    "paymentRequestId": "05221501099104",
    "paidAmount": {
      "value": "60000.00",
      "currency": "IDR"
    },
    "totalAmount": {
      "value": "60000.00",
      "currency": "IDR"
    },
    "trxDateTime": "2022-11-21T11:22:18Z",
    "referenceNo": "2023052200100000026",
    "journalNum": "6200423",
    "flagAdvise": "N",
    "billDetails": [
      {
        "billName": "GP-088809283580"
      }
    ],
    "freeTexts": []
  },
  "additionalInfo": {}
}
```

#### Sample Body Response Negatif — contoh BTN

```json
{
  "responseCode": "4012501",
  "responseMessage": "Access Token Invalid"
}
```

#### Catatan integrasi dan kontradiksi

Contoh PDF Request dan Response Normal **bukan JSON valid**: ada koma trailing dalam `billDetails`, dan pada Response kurang koma setelah `virtualAccountNo`. Dokumentasi mencatat keduanya apa adanya dan memberikan *minimal syntax fix* terpisah. `paidAmount` dan `totalAmount` optional object tetapi child-nya M jika object ada; beberapa sample ID/timestamp lebih panjang dari tabel. Validasi autentikasi bank dan idempotency wajib sebelum menyatakan invoice lunas.

### 21.10. Contoh aplikasi Liga Top Skor multi-tenant — payload ilustratif, BUKAN contoh PDF

**Beda dari dokumentasi BTN:** contoh di bawah hanya menjelaskan variasi bisnis SSB yang disampaikan senior BTN; validitas routing rekening tenant harus dibuktikan lewat DEV merchant Jubelse. Nomor rekening di bawah DUMMY.**

```json
{
  "partnerServiceId": "    93333",
  "customerNo": "123456789012",
  "virtualAccountNo": "    93333123456789012",
  "virtualAccountName": "Kevin Kamaluddin",
  "trxId": "BTN0012345",
  "totalAmount": {
    "value": "200000.00",
    "currency": "IDR"
  },
  "virtualAccountTrxType": "F",
  "expiredDate": "",
  "additionalInfo": {
    "description": "12345679237",
    "payment": "FEE PETOJO",
    "paymentCode": "330088",
    "currentAccountNo": "32155588101"
  }
}
```

Pada `dedicated_tenant` dan subscription SaaS LTS, field `additionalInfo.currentAccountNo` pada contoh aplikasi bernilai **`""`**; pada LTS Student VA **wajib memakai Giro BTN milik tenant**. Jika Giro tenant tidak ada atau routing ditolak, blok pembayaran dan jangan menggantinya ke default Giro Jubelse. Ketika token responseCode sukses dan Create responseCode sukses, **jangan** otomatis menyatakan invoice lunas. Semua request nyata harus melewati snapshot immutable merchant/tenant/rute dan BTN Payment callback yang terautentikasi.

### 21.11. Ketentuan pengujian kontrak yang wajib dicakup AI agent

1. Test fixtures parsable untuk 9 request + 9 normal response + 9 negative response (Payment normal/request PDF invalid diabadikan sebagai text dan fixture syntax-only terpisah).
2. Test masing-masing response code menurut sample tanpa menyimpulkan semua error serupa adalah Giro tidak valid.
3. Test struktur `virtualAccountData`: object vs array (`report` array, `inbound-inquiry` sampel object), `additionalInfo` object, dan `paidBills` string.
4. Test perbedaan batas request vs response serta dokumentasikan field example-only. Jangan **strict-reject** payload bank nyata semata-mata karena kontradiksi panjang tabel sampai ada hasil DEV/PIC; tetap amankan input dari data berbahaya/ukuran ekstrem.
5. Test signature pada **exact JSON bytes sent** dan path yang tepat; sign empty `currentAccountNo` sebagai string kosong, bukan `null` atau field absent, sesuai skenario yang direncanakan.
6. Test status non-lunas `paymentFlagStatus=01`, `paidAmount=0.00`, `Transaction Incomplete`.
7. Untuk inbound `/inquiry` dan `/payment`, kontrak validasi signature/callback bank masih perlu bukti dari BTN sebelum mengizinkan perubahan status uang.
8. Jangan gunakan mock success sebagai bukti provisioning real DEV/UAT; tes token DEV yang secara eksplisit diminta pengguna hanya boleh mengakses Get Access Token B2B dengan target DEV yang telah diverifikasi. Tidak boleh mengirim VA finansial di fase tersebut.

## 22. Phase 04B.3 inbound contract gate — repository verification, 18 Oct 2026

This section records a source audit against the official BTN SNAP VA Collections v2.04 PDF and the current Laravel repository. It does not assert that inbound payment processing is implemented or bank-verified.

### 22.1 What BTN documents

- PDF printed pages 29–33 (PDF pages 30–34) document BTN-to-partner `POST /snap/v1/transfer-va/inquiry` and `/snap/v1/transfer-va/payment`. For Payment, the table marks `partnerServiceId`, `customerNo`, `virtualAccountNo`, and `paymentRequestId` mandatory; `trxId` is conditional and mandatory when the VA was created through Create VA. `paidAmount` and `totalAmount` are optional objects whose `value` and `currency` members are mandatory when present.
- The Payment response example shows `responseCode="2002500"` and `paymentFlagStatus="00"`; the negative example shows `4012501` / `Access Token Invalid`. The PDF examples have JSON punctuation/field-length inconsistencies already recorded in Section 21.9.
- PDF pages 8–12 describe OAuth Bearer and RSA/HMAC signatures for API access, with the HMAC string-to-sign containing an AccessToken. They do not specify how BTN authenticates a BTN-to-partner callback, which party obtains/issues the callback Bearer token, what key verifies an inbound `X-SIGNATURE`, or callback timestamp/replay/acknowledgement rules. The general outbound API header/signature section is not sufficient evidence to reuse that scheme for inbound callbacks.
- The PDF documents the inbound Inquiry response sample, but the response table/sample disagree on the `virtualAccountData` shape and several field constraints. Do not expose an Inquiry endpoint until BTN confirms which response contract and authentication apply.

### 22.2 Repository state found during Phase 04B.3 preparation

- `routes/api.php` and `routes/api/pwa/student.php` contain no BTN `/inquiry` or `/payment` callback route or 503 placeholder. The existing Student payment-status endpoint remains an authenticated, read-only PWA endpoint.
- The repository contains `btn_va_lifecycle_accounts` and `btn_va_lifecycle_operations` for VA creation/routing snapshots. It contains no model or migration creating `btn_payment_events` or `bank_receipts`; the names occur only in `ModeSwitchPreflight`'s legacy table checks. The Phase 04B.3 prompt's assertion that those event/receipt tables already exist is not supported by repository migration/model evidence.
- Finance has `finance_payment_attempts` and `finance_payments`. `FinancePayment.payment_attempt_id` is unique; existing `SettleFinancePayment` is an operator/manual workflow that caps payment to outstanding balance and writes `fee_amount=0`. It is not a BTN callback settlement contract and does not itself establish provider-event identity, callback authentication, or BTN fee handling.
- A successful Create VA operation is only evidence that BTN created/accepted a VA; it is not evidence that a payment occurred. No callback or financial state was changed during this audit.

### 22.3 Activation and implementation gate

Inbound callback authentication and acknowledgement semantics remain **UNCONFIRMED** with BTN. No public callback route, callback signature verifier, payment-event persistence, or automatic Finance settlement may be activated until BTN supplies a callback-specific authentication/key-validation contract and confirms ACK/error/retry behavior. Do not infer inbound verification from the existing outbound token/HMAC client.

After BTN confirmation, implement the inbound event ledger with a unique provider transaction/event identity, immutable merchant/mode/tenant/VA/invoice correlation, reconciliation states, and atomic Finance settlement. Require exact transaction matching and supported Finance amount/fee rules before posting. Keep unmatched, conflicting, partial, overpaid, stale, and VA `sending`/`unknown` events for reconciliation without creating a Finance payment. Never settle by VA number alone.

**Phase 04B.3 status:** blocked before callback implementation and automatic settlement. No BTN request, operational database mutation, or Finance write was performed. Required operator follow-up is to obtain BTN's callback-specific auth/signature/key ownership, timestamp/replay tolerance, ACK/error response codes and retry rules, and clarification of payment identifiers/amount/fee semantics; then update this contract before enabling a public endpoint.

## 23. Phase 04B.3A internal payment processing foundation — local implementation

This phase adds internal persistence and processing behind a trusted-notification value object. It does not supply BTN callback authentication and is not evidence of a bank-compatible callback.

- `btn_payment_events` is now defined by an additive repository migration. Its event key is a SHA-256 digest of the scoped bank identifiers (merchant profile, partnerServiceId, normalized VA and paymentRequestId); this is only an idempotency key, never authentication evidence. A separate fingerprint detects conflicting content reusing that key.
- The event ledger stores known transaction identifiers, amount/currency values, safe channel/source-bank metadata, verification/processing/reconciliation state, correlation ID, and optional Finance/VA links. It does not store raw callback bodies, extra free text, hashed source account values, headers, tokens or signatures.
- `bank_receipts` was not added: Finance has no existing receipt table/model dependency, and the new BTN event links directly to `finance_payments` while Finance's existing receipt/PDF behavior reads the payment ledger. Creating a duplicate receipt ledger would add no required relationship in this phase.
- `VerifiedBtnPaymentNotification` cannot be constructed from production request input; its synthetic fixture factory is limited to `APP_ENV=testing`. The container binds inbound authentication to a fail-closed implementation. No public BTN callback route is registered.
- The matcher requires merchant snapshot, partnerServiceId, VA, customerNo and Create `trxId`; it then checks the successful Create operation snapshot, Student/Tenant/invoice/attempt ownership, active VA, full exact IDR amount and outstanding state. VA number alone never selects an invoice.
- Settlement uses the shared Finance posting service. The BTN adapter permits only an exact full invoice payment with no inferred fee or partial amount. `FinancePayment.settled_at` remains null because a payment notification is not proof of settlement to a receiving account. Event, Finance payment, attempt and invoice changes share one transaction; event persistence is committed first so an unexpected settlement rollback leaves a retryable received event.
- Duplicate notifications reuse the unique scoped event key. Same-key/different-content notifications are marked `conflicting_duplicate`; row locks plus database uniqueness and the existing unique Finance `payment_attempt_id` protect one business payment effect. Unmatched or conflicting data stays in reconciliation without posting Finance.
- Automated SQLite feature tests and isolated PostgreSQL concurrency verification are test-only. The migration must not be applied to an operational database until its target/schema has been reviewed. BTN callback authentication, Inquiry response/ACK contract, and live DEV/UAT verification remain blocked pending BTN confirmation.

## 24. Phase 04B.4 outbound observation and reconciliation foundation — local implementation

This section records local backend behavior added against the documented v2.04 examples. It is not evidence of BTN DEV/UAT acceptance.

- Existing outbound `inquiry-va` and `update-va` lifecycle methods were retained and tightened. Inquiry only confirms the local VA when its returned identity, currency, and exact amount match the immutable local account snapshot. A mismatch remains `unknown`; Inquiry does not settle an invoice or overwrite the local amount/expiry. An unresolved Create/Update is reconciled only when the Inquiry result matches that operation's requested amount and expiry.
- Update VA remains an explicit internal operation; no automatic billing-cycle update was added. It requires an active VA, a payable invoice without Finance payment history, exact full outstanding amount, no conflicting pending attempt or unresolved payment event, and unchanged merchant/routing snapshots. The additive `previous_state_encrypted` field preserves the prior amount/name/expiry for audit. Local account values change only with a validated provider response, atomically with the operation result. These local checks do not establish that the BTN merchant safely serializes a simultaneous external payment and Update; that behavior remains a live integration/PIC confirmation gate.
- Outbound Status is implemented at `POST /snap/v1/transfer-va/status` through the existing token, serializer, signing, and HTTP client. The implementation uses documented sample success `2002600` and sends the existing stored identifier strings without inventing padding. It uses a one-shot call and does not retry an ambiguous Status request. The PDF's service-code table/example mismatch (`25` versus response sample `2002600`/`4012601`) and request/response length inconsistencies remain unresolved. A successful Status operation stores an encrypted observation only; **no `paymentFlagStatus` value creates a Finance payment or marks an invoice paid**. Only `01` is labeled incomplete per the documented sample; other values remain unmapped observations.
- `btn:payments-reconciliation-report` is read-only and reports counts for unknown VA operations, received/unmatched/conflicting payment events, duplicate notification deliveries, amount/merchant/invoice mismatches, bank-status/Finance observation mismatches, duplicate visible VA invoice contexts, and BTN Finance payments without settlement confirmation. It sends no BTN requests and performs no Finance writes.
- No public callback route, inbound authenticator, payment settlement from Status, automatic scheduler, or billing-cycle change was introduced. `GET /api/v1/pwa/student/bills/{bill}/payment-status` remains read-only and unchanged.
- PostgreSQL concurrency tests use only the explicitly guarded `127.0.0.1:55432/sims_phone_registry_test` service. The new operation snapshot migration was applied only by test `migrate:fresh` on that isolated database; no application database migration was run.

## 25. Phase 04B.3B inbound handlers — local implementation, 18 Oct 2026

Root callback paths are registered as `POST /snap/v1/transfer-va/inquiry` and `POST /snap/v1/transfer-va/payment`. They are implemented handlers, but production authentication bindings remain fail-closed. The registered paths therefore return the documented sample auth errors (`4012401` / `4012501`) until BTN supplies and Liga Top Skor configures a callback-specific trust contract. This is not live-ready.

### Inquiry mapping

- The handler authenticates before validating or reading bill details. It accepts mandatory `partnerServiceId`, `customerNo`, `virtualAccountNo`, and `inquiryRequestId`, and tolerates documented length/sample conflicts with conservative local ceilings. `channelCode` accepts either JSON number or string. Both `additionalInfo` and the table typo `additionalIfo` are tolerated. Unknown optional fields are ignored.
- The verified merchant identity and normalized partner service id scope lookup. The existing VA must match customer, exact tenant/merchant snapshot, and student payer identity, be active, and resolve to exactly one `issued`/`overdue` invoice without a Finance payment. Its BTN `FinancePaymentAttempt` must still be pending, unpaid, and have an exact IDR amount match with both invoice and VA snapshots. The response maps amount, currency, name, VA, invoice number, and inquiry ID from those records. Inquiry creates no VA, attempt, event, or Finance payment.
- The formatter follows the PDF normal sample: `virtualAccountData` object, `inquiryStatus="00"`, bilingual success reason, `billDetails[]`, amount objects, `virtualAccountTrxType="1"`, and `additionalInfo={}`. It omits `subCompany` and `feeAmount` because repository data is not sourced and fee semantics are unspecified. The PDF says `virtualAccountData` is an array in the response definition but an object in its sample; implementation follows the sample. `billCode="01"` and `virtualAccountTrxType="1"` are sample literals pending BTN confirmation, not routing identifiers.
- Invalid JSON/schema maps to `4002400` / `4002401`; no unique payable VA maps to generic `4042411` (`404XX11` in the response-code table). BTN has not confirmed which Inquiry business error/ACK body it expects for missing, paid, or ambiguous context.

### Payment mapping and trust boundary

- A request parser checks documented required identifiers, conditional amount-object children, arrays, and optional fields. It allows conservative upper lengths where PDF examples exceed table lengths and cross-checks DTO fields against the decoded body. The authenticator remains the only production authority allowed to create `VerifiedBtnPaymentNotification`.
- After authentication and schema checks, the controller calls the existing `BtnPaymentEventProcessor`; it does not create another processor or settle directly. The existing matcher, immutable VA/merchant/tenant checks, event ledger, Finance adapter, and `FinancePaymentPostingService` remain responsible for matching and atomic posting. Payment response `2002500` / `paymentFlagStatus="00"` is returned only when the processor confirms `processed`, including a previously processed duplicate. `settled_at` remains null.
- Unmatched, conflicting, non-payable, or failed/uncertain processing returns generic `5002500` without internal detail or false success ACK. This is a conservative local mapping to the PDF `500XX00` general-error family; BTN retry/ACK semantics are unconfirmed. Schema failures use the PDF `400XX00` / `400XX01` families.
- No raw callback body, bearer token, signature, source-account hash, or free text is persisted by the event ledger. Event uniqueness/fingerprint, DB locks, and unique Finance payment-attempt relation remain duplicate/concurrency controls.

### Authentication activation gate

The bundled PDF pp.9–12 OAuth/RSA/HMAC material describes API access and an HMAC input containing an access token. It does not establish who issues a bearer token for BTN→Liga Top Skor callbacks, inbound merchant secret/key ownership, token-to-merchant binding, callback signature canonicalization over raw body, timestamp/replay tolerance, required headers, or ACK/retry semantics. Outbound Liga Top Skor credentials are not reused. `BtnInboundInquiryAuthenticator` and `BtnInboundPaymentAuthenticator` are bound to unavailable fail-closed services; there is no environment-variable or test bypass on production routes. Automated synthetic fixtures are test-only.

Minimum BTN evidence needed before production activation: callback-specific token issuer/provisioning and validation method; merchant binding; inbound signature algorithm, key ownership/provisioning and exact signed bytes/string-to-sign; timestamp and `X-EXTERNAL-ID` replay rules; required header/network/Origin/CHANNEL-ID behavior; accepted ACK/error codes and retry schedule; and authoritative payment event identifiers/partial/fee semantics. Local fixtures establish handler and existing processor behavior only. No BTN DEV callback compatibility has been demonstrated.

**Phase 04B.3B status:** handlers and local tests implemented; authentication activation **BLOCKED**; local callback activation **NO-GO** for unverified requests; BTN DEV **NO-GO**; production **NO-GO**. No operational database migration, real BTN request, credential change, or real payment was made.
# Koreksi asal identifier Transfer VA Status (backend, 19 Okt 2026)

Transfer VA Status memakai identifier transaksi bank yang sudah diterima dan tersimpan pada alur callback terkait. `inquiryRequestId` bukan `trxId`: nilai ini berasal dari request **inbound** BTN `POST /snap/v1/transfer-va/inquiry` untuk merchant, VA, dan transaksi yang sama. `paymentRequestId` berasal dari request **inbound** BTN `POST /snap/v1/transfer-va/payment` dan hanya dikirim pada Status jika nilai aktualnya sudah tercatat serta terhubung ke Inquiry tersebut. Karena field Status ini optional menurut tabel kontrak, nilainya dihilangkan jika belum tersedia.

Jangan membuat ID baru untuk polling Status, menurunkan ID dari invoice UUID, menyamakan `paymentRequestId` dengan `inquiryRequestId` secara otomatis, atau mengubah ID melalui padding/truncation numerik. Contoh ID di PDF adalah contoh payload, bukan transaksi aktual. Panjang pada tabel dan contoh BTN saling tidak konsisten; simpan nilai bank persis seperti diterima dan kirim nilai tersimpan apa adanya.

Tiga operasi berikut berbeda: outbound `inquiry-va` memeriksa VA dan memakai `trxId`; inbound `transfer-va/inquiry` adalah callback BTN yang membawa `inquiryRequestId`; outbound `transfer-va/status` memakai `inquiryRequestId` tersimpan dan `paymentRequestId` aktual bila tersedia. Bila tidak ada Inquiry inbound terautentikasi, backend tidak memanggil Status dan mengembalikan `BTN_INQUIRY_IDENTIFIER_UNAVAILABLE` tanpa mengubah status Finance.

Identifier Inquiry dicatat hanya setelah authenticator callback berhasil. Authenticator inbound tetap fail-closed sampai kontrak autentikasi BTN tersedia; tidak ada bypass production. Inquiry/Status tidak membuat `FinancePayment` dan tidak melunasi invoice. Hanya Payment callback terautentikasi yang diteruskan ke processor dan settlement Finance yang ada.

Jika ada operasi Status terdahulu berstatus `unknown`, key baru tidak mengirim ulang request dan tidak menghapus operasi tersebut. Backend meminta rekonsiliasi dengan `BTN_STATUS_RECONCILIATION_REQUIRED`. Bila Inquiry ID tepercaya juga belum tercatat, pesan `BTN_INQUIRY_IDENTIFIER_UNAVAILABLE` menjelaskan prasyarat yang masih kurang; tidak ada request ke BTN pada kedua kondisi.

