---
status: accepted
date: 2026-11-30
decision-makers: Marc Schwartz
---

# One API key for the Mijn Omgeving, checked by the app

## Context and Problem Statement

Access to the register must be denied by default ([0001](0001-dedicated-nextcloud-app.md)). The Mijn Omgeving is the
only client: its backend calls the API server to server, behind the hosting-level protection (mTLS, IP whitelist)
described in the hosting guide ([0002](0002-hmac-by-mijn-omgeving.md)). Every audit entry records the calling client as
`bron` ([0008](0008-audit-by-identiteit-uuid.md)). How does a request prove that it comes from the Mijn Omgeving?

## Decision Drivers

- Every endpoint is closed unless the request is authenticated, decided in one place.
- A copy of the database or the configuration must not reveal a usable credential.
- Guessing the credential must be slowed down and finally blocked.
- The register must stay simple enough to hand over.
- The Mijn Omgeving is the only client and uses every endpoint.

## Considered Options

1. A static API key, issued with `occ` and checked by a middleware of the app
2. A technical Nextcloud user with an app password, sent with HTTP basic authentication
3. Short-lived tokens through OAuth2 client credentials or a signed JWT

## Decision Outcome

Chosen option: **1, a static API key checked by the app.**

- An administrator runs `occ contactgegevensregister:api-key:generate`. It prints a random key of 64 alphanumeric
  characters once. The register stores only its SHA-256 hash, as a sensitive app config value.
- There is one active key at a time. `--replace` generates a new key, and the old one stops working at once.
  `occ contactgegevensregister:api-key:revoke` deletes the key, which closes the API.
- The client sends the key in the `X-Api-Key` header. Not in `Authorization: Bearer`, because Nextcloud tries every
  Bearer value as one of its own app tokens.
- A middleware checks the key before every controller of the app. Without a configured key every request is refused.
  A missing or wrong key gets a `401` and counts as a failed attempt for Nextcloud's brute force protection, which
  blocks the IP address with a `429` once it has made too many.
- The endpoints stay `#[PublicPage]`, because the caller is not a Nextcloud user.
- There are no scopes: the key gives access to every endpoint.
- `bron` in the audit log is the fixed name of the one client, `mijn-omgeving`.

### Consequences

- Good, because access is decided in one middleware: a new endpoint is closed without having to remember anything.
- Good, because the register holds only a hash. A random key this long can't be found from its hash, so no slow
  password hash is needed.
- Good, because the caller is not a Nextcloud user, so the credential gives no access to files, WebDAV or the web UI.
- Good, because the code is small: one service, one middleware and two `occ` commands.
- Bad, because a key rotation interrupts the API until the new key is configured in the Mijn Omgeving. Both have to
  be changed in the same maintenance window.
- Bad, because a static key that leaks stays valid until it is replaced. The hosting-level protection limits who can
  use it.
- Neutral, because a second client, or scopes, would need a table of clients instead of a single config value. That
  is a new decision when it comes up.

### Confirmation

Tests show that a request without a key, with a wrong key, or while no key is configured gets a `401` and registers a
failed attempt, and that the right key reaches the controller. Tests show that `generate` refuses to replace an
existing key without `--replace`, and that `revoke` closes the API.

## Pros and Cons of the Options

### 1. Static API key checked by the app

- Good, because it is decoupled from Nextcloud users and sessions.
- Good, because the check is deny by default and lives in one place.
- Bad, because issuing, storing and checking the key is code of the app.

### 2. Technical Nextcloud user with an app password

- Good, because Nextcloud issues, stores, revokes and throttles app passwords.
- Bad, because the register would depend on a real user account, which also has files, WebDAV and possibly a web
  login.
- Bad, because each endpoint would have to check that the logged-in user is the technical user, which is easy to
  forget on a new endpoint.

### 3. OAuth2 client credentials or a signed JWT

- Good, because tokens are short-lived, so a leaked token expires.
- Bad, because Nextcloud offers no client credentials flow, so the app would have to build token issuing, signing
  and validation itself.
- Bad, because it is a lot of machinery for one client behind mTLS.

## More Information

- Scopes and a second active key were rejected because there is one client that uses every endpoint.
