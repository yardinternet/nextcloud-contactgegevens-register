# Contactgegevens Register

Afgeschermd register dat een gepseudonimiseerde identiteit (BSN via DigiD, of een bedrijfsidentificatie via
eHerkenning) koppelt aan geverifieerde, versleutelde e-mailadressen en telefoonnummers en een voorkeurskanaal.

De app is bedoeld voor gebruik met de Mijn Omgeving van een gemeente. Daar is na inloggen een BSN of KvK-nummer
bekend, maar geen contactgegevens. De backend van de Mijn Omgeving pseudonimiseert en versleutelt; het register ziet
nooit een BSN, KvK-nummer, e-mailadres of telefoonnummer in platte tekst. Veldnamen volgen de API-standaard
Klantinteracties.

## Vereisten

- Nextcloud 34 of 35
- PHP 8.3 of hoger
- MySQL 8.0+, PostgreSQL 10+ of SQLite (Oracle wordt niet ondersteund)

## Development

Installeer de dependencies (inclusief de tools onder `vendor-bin/`):

```bash
composer install
```

Beschikbare scripts:

| Commando                 | Omschrijving                                        |
|--------------------------|-----------------------------------------------------|
| `composer lint`          | PHP syntax check                                    |
| `composer cs:check`      | Code style controleren (php-cs-fixer)               |
| `composer cs:fix`        | Code style automatisch herstellen                   |
| `composer psalm`         | Statische analyse                                   |
| `composer test:unit`     | Unit tests (draaien binnen een Nextcloud-installatie) |
| `composer openapi`       | `openapi.json` opnieuw genereren                    |
| `composer rector`        | Rector refactorings toepassen                       |

Commits volgen de [Conventional Commits](https://www.conventionalcommits.org/) conventie; dit wordt in CI
gecontroleerd voor pull requests.

## Authenticatie

Elke aanroep van de API heeft een access token nodig in de header `Authorization: Bearer <token>`. Een client haalt
een access token op met een refresh token. Zie [ADR 0012](adr/0012-access-and-refresh-tokens.md) voor de achtergrond.

Genereer per client een refresh token:

```bash
occ contactgegevensregister:api-token:generate --user-ip-address 203.0.113.7
```

Het token wordt één keer getoond en is twee jaar geldig. `--user-ip-address` is het IP-adres van de client: het token
werkt alleen vanaf dat adres. Staat Nextcloud achter een reverse proxy, dan moet `trusted_proxies` goed zijn
ingesteld, anders ziet Nextcloud het adres van de proxy in plaats van dat van de client.

De client wisselt het refresh token in voor een access token, dat één uur geldig is:

```bash
curl -X POST https://nextcloud.example.com/ocs/v2.php/apps/contactgegevensregister/api/v1/auth/access-token \
  -H 'Authorization: Bearer <refresh token>' \
  -H 'OCS-APIRequest: true' \
  -H 'Accept: application/json'
```

Vervang de secrets waarmee de tokens zijn ondertekend. Let op: hierdoor worden alle uitgegeven tokens van alle clients
direct ongeldig.

```bash
occ contactgegevensregister:api-token:generate:secret
```

## Licentie

[AGPL-3.0-or-later](LICENSE)
