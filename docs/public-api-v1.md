# Public API V1

Provider app ID: `flzrecruitment`  
Namespace: `OCA\FlzRecruitment\PublicApi\V1`  
Contract version: `1.0`

## Versionshandshake (FR-02)

`OCA\FlzRecruitment\PublicApi\V1\Contract` is the central handshake class of
this public V1 boundary: `Contract::APP_ID === 'flzrecruitment'`,
`Contract::VERSION === '1.0'`, and `Contract::supports($requestedVersion)`
returns `true` only for exactly `1.0`. Consumers check activation, then
`class_exists(Contract::class)`, then `Contract::supports('1.0')` and treat
any other outcome fail-closed (ignore the event — never rights, never
fallback data).

## Application hired event

`ApplicationHiredEvent` is dispatched exactly once after a successful status
transition to `hired`. The data scope is limited to process and organization
identifiers (`applicationId`, `fromStatus`, `areaKey`, `actorUid`,
`occurredAt`) — no names, no contact data. The event exposes
`CONTRACT_VERSION = Contract::VERSION` and `contractVersion()`.
Invalid values (non-positive ID, `fromStatus` empty or `hired`, malformed
area key or actor UID) throw `InvalidArgumentException`.

Fail-closed semantics: without a listener the event is a valid no-op;
consumers must never assume the provider is installed. Contract test:
`tests/Contract/PublicApiV1ContractTest.php` (handshake, minimal V1 surface,
data minimization, no-op without listener, `InvalidArgumentException` on
manipulated values).

## Compatibility

V1 changes are additive. A breaking semantic or type change requires a new
major public namespace and consumer migration.
