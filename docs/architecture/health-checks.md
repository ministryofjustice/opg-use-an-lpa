# Health checks

The health checks of the actor (use), viewer and API services follow
[OPG ADR-007](https://docs.opg.service.justice.gov.uk/documentation/adrs/adr-007.html), which defines three levels of
check. This document summarises those checks and the changes made to adopt them (branch `UML-3493-healthcheck`).

## Endpoints

All endpoints are available on the API, actor and viewer services.

| Path                         | Purpose                                                       | Served by          | Healthy           | Unhealthy        |
|------------------------------|---------------------------------------------------------------|--------------------|-------------------|------------------|
| `/health-check`              | Container check: nginx and PHP-FPM are up and connected       | nginx + PHP-FPM    | `200` JSON        | `502`/`504`      |
| `/health-check/service`      | Service check: the service works within its own boundary      | PHP application    | `200` JSON        | `503` JSON       |
| `/health-check/dependencies` | Dependency check: the external services we rely upon         | PHP application    | `200` JSON        | `503` JSON       |
| `/healthcheck`               | **Deprecated** alias of `/health-check/service`               | PHP application    | `200` JSON        | `503` JSON       |

Previously only `/healthcheck` existed. It always returned `200`, reported health only in the response body and
mixed the service's own health with that of its dependencies.

### `/health-check` (container)

An nginx `location = /health-check` in each `docker/web/default.conf.template` forwards the request directly to
PHP-FPM's built-in ping (`ping.path = /ping` in `fpm-pool.ini`). No application code, framework, middleware,
session (KMS) or rate limiting (Redis) is involved, so the check only fails when the container genuinely needs
cycling. Short FastCGI timeouts (2s) make it fail quickly when PHP-FPM is unavailable, and it is not access logged.

The response body matches the container check of Make an LPA (`opg-lpa`), and is set by `ping.response` in
`fpm-pool.ini` from the `CONTAINER_VERSION` environment variable (empty when running locally):

```json
{"ok": true, "tag": "<container version>"}
```

PHP-FPM always labels its ping response `text/plain`, so nginx replaces this with `application/json`. On the
front this is done in the internal PHP server block, so the public server's security headers are still applied.

The existing ECS `app` container check (`docker/app/health-check.sh`) is unchanged.

### `/health-check/service`

- **API**: checks DynamoDB is reachable by looking up a non-existent actor user.
  ```json
  {"version": "...", "dynamo": {"healthy": true, "response_time": 0.01}, "healthy": true}
  ```
- **Front (actor/viewer)**: calls the API's `/health-check/service` and reports its result.
  ```json
  {"healthy": true, "version": "...", "api": {"healthy": true, "response_time": 0.05, "...": "..."}}
  ```

### `/health-check/dependencies`

Follows the response format used by `opg-lpa`: an overall `ok` plus `ok` and `details` for each dependency.
`response_time` (seconds) is retained from the original `/healthcheck` to help spot slow dependencies.

- **API** checks:

  | Key              | Check                                                                    |
  |------------------|--------------------------------------------------------------------------|
  | `sirius_api`     | Signed `GET {sirius}/v1/healthcheck`                                     |
  | `lpa_store_api`  | Signed `GET {lpa store}/health-check`                                    |
  | `lpa_codes_api`  | Signed `GET {lpa codes}/v1/healthcheck`                                  |
  | `iap_images_api` | Signed `GET {iap images}/v1/healthcheck`                                 |
  | `one_login`      | `GET` of the OneLogin OpenID discovery document (`ONE_LOGIN_DISCOVERY_URL`) |
  | `notify`         | GOV.UK Notify `getTemplate` using our API key (no email is sent)         |

  ```json
  {
    "ok": true,
    "version": "...",
    "sirius_api": {"ok": true, "details": {"response_code": 200, "response_time": 0.04}},
    "notify": {"ok": true, "details": {"response_time": 0.1}}
  }
  ```

  Exceptions are logged (`Dependency health check for {dependency} failed`) rather than returned, because the
  endpoint is publicly reachable. The Notify client is resolved lazily, so a missing `NOTIFY_API_KEY` is reported as
  `notify` not ok rather than failing the whole endpoint.

- **Front (actor/viewer)**: calls the API's `/health-check/dependencies` and returns
  `{"ok": ..., "version": ..., "dependencies": {<API response>}}`.

## Monitoring and infrastructure changes

| Consumer                                      | Before         | After                   |
|-----------------------------------------------|----------------|-------------------------|
| Load balancer target groups (use, viewer)     | `/home`        | `/health-check`         |
| Route53 health check (`modules/dns`)          | `/` (redirected to GOV.UK) | `/health-check/service` |
| `path-to-live.yml` post-deploy checks         | `/healthcheck` | `/health-check/service` |
| CloudWatch Insights query log filter          | excluded `GET /healthcheck` | also excludes `GET /health-check` |

`/healthcheck` is kept as an alias (not an HTTP redirect, which `curl` without `-L` would not follow) so that any
other existing monitoring keeps working. It can be removed once nothing uses it.

## Code changes

- **API** (`service-api/app/src/App/src/Handler/HealthCheck/`): `HealthcheckHandler` replaced by
  `ServiceHealthCheckHandler` and `DependenciesHealthCheckHandler`, with factories. `EmailClient::healthCheck()`
  added for the Notify check.
- **Front** (`service-front/app/src/Common/src/`): `HealthcheckHandler` replaced by
  `Handler/HealthCheck/{Service,Dependencies}HealthCheckHandler` and the shared
  `Service/HealthCheck/ApiHealthCheck`, which recovers the API's JSON body when the API responds `503`.
- **Routes**: `config/routes.php` in both services, for actor and viewer.
- **Tests**: unit tests for all new handlers, factories and services. The smoke feature
  `tests/features/check-service-status.feature` covers the container, service, dependencies and legacy endpoints.
