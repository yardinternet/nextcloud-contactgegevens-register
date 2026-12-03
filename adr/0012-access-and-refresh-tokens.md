---
status: accepted
date: 2026-12-03
decision-makers: Marc Schwartz, Freek de Kruijff
---

# Access and refresh tokens, issued and checked by the app

## Context and Problem Statement

Access to the register must be denied by default ([0001](0001-dedicated-nextcloud-app.md)). The Mijn Omgeving is the
client: its backend calls the API server to server, behind the hosting-level protection (mTLS, IP whitelist)
described in the hosting guide ([0002](0002-hmac-by-mijn-omgeving.md)). How does a request prove where it comes from,
without a credential that stays valid forever once it leaks?

## Decision Drivers

- Every endpoint is closed unless the request is authenticated, decided in one place.
- The credential that is sent with every request must expire by itself.
- A leaked credential must not be usable from another server.
- More than one client must be possible without sharing a credential.
- Guessing the credential must be slowed down and finally blocked.
- The register must stay simple enough to hand over.

## Considered Options

1. A static API key, issued with `occ` and checked by a middleware of the app
2. A technical Nextcloud user with an app password, sent with HTTP basic authentication
3. A long-lived refresh token and a short-lived access token, both signed JWTs issued by the app
4. OAuth2 client credentials through an external identity provider

## Decision Outcome

Chosen option: **3, a refresh token and an access token, both signed JWTs issued by the app.**

- Both tokens are JWTs signed with HMAC-SHA256. Each token type has its own random secret of 64 alphanumeric
  characters, so an access token is never accepted as a refresh token or the other way around. The secrets are stored
  as sensitive app config values.
- An administrator runs `occ contactgegevensregister:api-token:generate --user-ip-address <ip>` once per client. It
  prints a refresh token, which is valid for two years. The first run also generates the two secrets.
- The client exchanges the refresh token for an access token with `POST /api/v1/auth/access-token`. An access token is
  valid for one hour. Every other endpoint accepts only an access token.
- A token holds the issuer (`iss`, the id of the Nextcloud instance), the audience (`aud`, the IP address of the
  client), the time of issue (`iat`) and the expiry time (`exp`). A token is accepted only if the signature is right,
  it has not expired, the issuer is this instance and the audience equals the IP address the request comes from.
- The issuer is the instance id and not the base URL, because the base URL depends on the host of the request, and
  `occ` has none.
- The audience of a refresh token is the IP address given to `occ`. The audience of an access token is the IP address
  that asked for it. So both tokens work from one address only.
- The client sends the token in the `Authorization: Bearer` header. Nextcloud first looks up every Bearer value as one
  of its own app tokens. It finds nothing and continues, so this costs one lookup and nothing else.
- The register does not store the tokens it issues. A single token can't be revoked.
  `occ contactgegevensregister:api-token:generate:secret` replaces both secrets, which makes every issued token invalid
  at once.
- A middleware checks the token before every controller of the app. Without secrets every request is refused. A
  missing or invalid token gets a `401` and counts as a failed attempt for Nextcloud's brute force protection, which
  blocks the IP address with a `429` once it has made too many.
- The endpoints stay `#[PublicPage]`, because the caller is not a Nextcloud user.
- There are no scopes: an access token gives access to every endpoint.

### Consequences

- Good, because the credential that travels with every request expires after an hour.
- Good, because a leaked token is useless from another IP address.
- Good, because every client gets its own refresh token.
- Good, because access is decided in one middleware: a new endpoint is closed without having to remember anything.
- Good, because the caller is not a Nextcloud user, so the credential gives no access to files, WebDAV or the web UI.
- Bad, because the register holds the signing secrets. Whoever can read the app config and the instance secret that
  encrypts it can sign tokens for any IP address.
- Bad, because one client can't be shut out by itself. Replacing the secrets shuts out every client, and each of them
  needs a new refresh token before the API works again.
- Bad, because a leaked refresh token stays valid for up to two years from the client's IP address. The hosting-level
  protection limits who can send from that address.
- Bad, because the check depends on Nextcloud seeing the real IP address of the client. Behind a reverse proxy that
  requires a correct `trusted_proxies` setting, or every client seems to have the address of the proxy.
- Bad, because a client whose IP address changes needs a new refresh token.
- Bad, because the app depends on a JWT library and the client has to fetch and renew access tokens.
- Neutral, because a token names its client only by IP address. Telling clients apart in the audit log
  ([0008](0008-audit-by-identiteit-uuid.md)) by name would need a client name in the token. That is a new decision when
  it comes up.

### Confirmation

Tests show that a request without a token, with an invalid token, or while no secrets are configured gets a `401` and
registers a failed attempt, and that a valid access token reaches the controller. Tests show that a token is refused
when it has expired, has a wrong signature, another issuer or another audience, or is of the other token type. Tests
show that the token endpoint accepts only a refresh token and hands out only an access token, and that replacing the
secrets makes earlier tokens invalid.

## Pros and Cons of the Options

### 1. Static API key checked by the app

- Good, because it is the least code, and the register would store only a hash of the key.
- Bad, because the key never expires and works from any address.
- Bad, because there is one key, so a second client has to share it.

### 2. Technical Nextcloud user with an app password

- Good, because Nextcloud issues, stores, revokes and throttles app passwords.
- Bad, because the register would depend on a real user account, which also has files, WebDAV and possibly a web
  login.
- Bad, because each endpoint would have to check that the logged-in user is the technical user, which is easy to
  forget on a new endpoint.

### 3. Refresh token and access token as signed JWTs

- Good, because the token that is sent with every request is short-lived.
- Good, because a token is bound to an IP address and checked without a database query.
- Good, because issuing a token for another client needs no change to the data model.
- Bad, because issued tokens are not stored, so a single token can't be revoked.
- Bad, because the signing secrets are a credential that the register has to keep.

### 4. OAuth2 client credentials through an external identity provider

- Good, because issuing, expiry and revocation are solved by a product made for it.
- Bad, because the register would depend on an identity provider that every installation has to host and configure.
- Bad, because Nextcloud offers no client credentials flow itself, so the app would still have to validate the tokens
  of the provider.

## More Information

- Storing the issued refresh tokens, so that one client can be revoked by itself, was left out while there are only
  one or two clients. It needs a table and commands to list and revoke tokens.
- Rotating the refresh token on every exchange was left out: it only helps when issued tokens are stored, so that a
  reused one can be detected.
- Scopes were left out because every client uses every endpoint.
